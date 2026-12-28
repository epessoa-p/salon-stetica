<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\CashSession;
use App\Models\CompanySetting;
use App\Models\GiftCard;
use App\Models\MembershipPlan;
use App\Models\Product;
use App\Models\Quote;
use App\Models\Sale;
use App\Models\SalePayment;
use App\Models\ServicePackage;

/**
 * Registra una venta ya cotizada: líneas, stock, membresías y paquetes,
 * comisiones, puntos, saldo a favor, cuenta por cobrar y caja. Lo usan el
 * cobro de la web (SaleController) y el de la app (API), así ambos guardan
 * exactamente lo mismo.
 */
class SaleRecorder
{
    public function __construct(
        protected CommissionService $commissions,
        protected MembershipService $memberships,
        protected LoyaltyService $loyalty,
        protected PackageService $packages,
        protected CreditService $credit,
        protected StockService $stock,
        protected ReceivableService $receivables,
        protected BranchResolver $branches,
        protected GiftCardService $giftCards,
    ) {
    }

    /**
     * Guarda la venta ya calculada por CheckoutService::quote(). Corre dentro
     * de una transacción (la abre quien llama).
     */
    public function record(array $validated, array $quote, int $companyId): Sale
    {
        $principalId = $validated['personal_id'] ?? null;

        // Sesión de caja (opcional): debe estar abierta y ser de la empresa.
        $session = null;
        if (!empty($validated['cash_session_id'])) {
            $session = CashSession::where('id', $validated['cash_session_id'])
                ->where('status', 'open')
                ->whereHas('register', fn ($q) => $q->where('company_id', $companyId))
                ->first();
        }

        $number = $this->nextSaleNumber($companyId);

        $sale = Sale::create([
            'company_id'              => $companyId,
            // La indicada, la de la caja, la del profesional o la única de la empresa.
            'branch_id'               => $this->branches->resolve($companyId, $validated['branch_id'] ?? null, $session?->id, $principalId, auth()->id()),
            'client_id'               => $validated['client_id'] ?? null,
            'personal_id'             => $principalId,
            'cash_session_id'         => $session?->id,
            'sale_number'             => $number,
            'client_name'             => $validated['client_name'] ?? null,
            'sale_date'               => now(),
            'subtotal'                => $quote['subtotal'],
            'tax'                     => $quote['tax'],
            'discount'                => round($quote['line_discounts'] + $quote['global_discount'], 2),
            'membership_discount'     => $quote['membership_discount'],
            'package_discount'        => $quote['package_discount'],
            'promotion_discount'      => $quote['promotion_discount'],
            'coupon_id'               => $quote['coupon']['id'] ?? null,
            'coupon_discount'         => $quote['coupon_discount'],
            'loyalty_points_redeemed' => $quote['redeem_points'],
            'loyalty_discount'        => $quote['loyalty_discount'],
            'total'                   => $quote['total'],
            'tip'                     => $quote['tip'],
            'credit_applied'          => $quote['credit_applied'],
            'gift_card_id'            => ($quote['gift_card_applied'] ?? 0) > 0 ? $quote['gift_card']['id'] : null,
            'gift_card_applied'       => $quote['gift_card_applied'] ?? 0,
            'on_credit'               => $quote['on_credit'],
            'quote_id'                => $this->convertibleQuoteId($validated['quote_id'] ?? null, $companyId),
            // La forma del pago, o «mixto» si se pagó con varias.
            'payment_method'          => $quote['payments']['main_method'] ?? $validated['payment_method'],
            'status'                  => 'completada',
            'notes'                   => $validated['notes'] ?? null,
            'created_by'              => auth()->id(),
        ]);

        foreach ($quote['lines'] as $line) {
            // Sin profesional en la línea, hereda el principal de la venta.
            $personalId = $line['personal_id'] ?: $principalId;

            // Un combo se guarda desarmado: una línea por componente.
            if ($line['kind'] === 'combo') {
                foreach ($line['components'] as $c) {
                    $sale->items()->create([
                        'service_id'  => $c['service_id'],
                        'product_id'  => $c['product_id'],
                        'combo_id'    => $line['combo_id'],
                        'personal_id' => $personalId,
                        'description' => $c['description'],
                        'quantity'    => $c['quantity'],
                        'unit_price'  => $c['unit_price'],
                        'discount'    => $c['discount'],
                        'total'       => $c['total'],
                    ]);
                    if ($c['product_id']) {
                        $this->stock->move($c['product_id'], -$c['quantity'], 'salida', $companyId, $number, 'Venta ' . $number, $sale->branch_id);
                    }
                }
                continue;
            }

            $item = $sale->items()->create([
                'service_id'           => $line['service_id'],
                'product_id'           => $line['product_id'],
                'membership_plan_id'   => $line['membership_plan_id'],
                'service_package_id'   => $line['service_package_id'],
                'client_membership_id' => $line['client_membership_id'],
                'client_package_id'    => $line['client_package_id'],
                'uses_session'         => $line['uses_session'],
                'personal_id'          => $personalId,
                'description'          => $line['description'] ?: $this->lineName($line),
                'quantity'             => $line['quantity'],
                'unit_price'           => $line['unit_price'],
                'discount'             => $line['discount'],
                'membership_discount'  => $line['membership_discount'],
                'package_discount'     => $line['package_discount'],
                'promotion_id'         => $line['promotion_id'],
                'promotion_discount'   => $line['promotion_discount'],
                'total'                => $line['total'],
            ]);

            if ($line['product_id']) {
                $this->stock->move($line['product_id'], -$line['quantity'], 'salida', $companyId, $number, 'Venta ' . $number, $sale->branch_id);
            }

            if ($line['membership_plan_id']) {
                $this->memberships->activateFromSale($sale, $item, MembershipPlan::withoutGlobalScopes()->findOrFail($line['membership_plan_id']));
            }

            if ($line['service_package_id']) {
                $this->packages->activateFromSale($sale, $item, ServicePackage::withoutGlobalScopes()->findOrFail($line['service_package_id']));
            }
        }

        // Citas que se cobran con esta venta: quedan ligadas y completadas.
        $this->linkAppointments($sale, $validated['appointment_ids'] ?? []);

        if ($sale->quote_id) {
            Quote::withoutGlobalScopes()->whereKey($sale->quote_id)->update(['status' => 'convertida', 'sale_id' => $sale->id, 'converted_at' => now()]);
        }


        // Puntos: primero el canje (ya descontado en el total), luego lo ganado.
        if ($quote['redeem_points'] > 0) {
            $this->loyalty->redeem($sale, $quote['redeem_points'], $quote['loyalty_discount']);
        }
        if ($this->loyalty->enabled($sale->company)) {
            $this->loyalty->earn($sale);
        }

        if ($quote['credit_applied'] > 0) {
            $this->credit->useInSale($sale, $quote['credit_applied']);
        }

        // Gift card: su dinero ya entró al venderla; aquí solo baja su saldo.
        if (($quote['gift_card_applied'] ?? 0) > 0) {
            $this->giftCards->useInSale($sale, GiftCard::withoutGlobalScopes()->findOrFail($quote['gift_card']['id']), $quote['gift_card_applied']);
        }

        if ($quote['on_credit']) {
            $this->receivables->createFromSale($sale, $quote['pending'], $quote['due_date']);
        }

        $plan = $quote['payments'] ?? null;
        if ($plan && $plan['lines']) {
            $this->recordPayments($sale, $plan, (float) $quote['tip'], $session);
            // Comisiones: con las reglas vigentes, ya con los pagos guardados (se reparten
            // en las monedas en que pagó la clienta). No se recalculan.
            $this->commissions->accrue($sale);

            return $sale;
        }

        // Ingreso en caja si hay sesión abierta: solo lo que entra en dinero
        // (lo pagado con saldo a favor no entra). La propina va en un
        // movimiento aparte: entra a la caja pero no es venta del salón.
        if ($session) {
            // A crédito entra solo el anticipo (menos la propina, que va aparte).
            $money = $quote['on_credit']
                ? round($quote['down_payment'] - $quote['tip'], 2)
                : round($quote['total'] - $quote['credit_applied'] - ($quote['gift_card_applied'] ?? 0), 2);
            if ($money > 0) {
                $session->movements()->create([
                    'type'           => 'ingreso',
                    'amount'         => $money,
                    'concept'        => 'Venta ' . $number,
                    'payment_method' => $validated['payment_method'],
                    'reference'      => (string) $sale->id,
                    'created_by'     => auth()->id(),
                ]);
            }

            if ($quote['tip'] > 0) {
                $session->movements()->create([
                    'type'           => 'ingreso',
                    'amount'         => $quote['tip'],
                    'concept'        => 'Propina venta ' . $number,
                    'category'       => 'Propinas',
                    'payment_method' => $validated['payment_method'],
                    'reference'      => (string) $sale->id,
                    'created_by'     => auth()->id(),
                ]);
            }
        }

        // Comisiones: se calculan ahora con las reglas vigentes y no se recalculan.
        $this->commissions->accrue($sale);

        return $sale;
    }

    /**
     * Un movimiento de caja por pago, cada uno en su forma y moneda, con la
     * propina repartida en proporción. El vuelto en otra forma o moneda queda
     * como cambio de moneda (traspaso): entra lo pagado de más en la forma del
     * pago y sale el vuelto en la suya, sin contar como venta ni como gasto.
     */
    protected function recordPayments(Sale $sale, array $plan, float $tip, $session): void
    {
        $lines = array_values($plan['lines']);
        $tips = PaymentPlan::splitTip($lines, $tip);
        $number = $sale->sale_number;
        $move = function (array $row) use ($session, $sale) {
            return $session?->movements()->create($row + ['reference' => (string) $sale->id, 'created_by' => auth()->id()]);
        };
        $fx = fn (array $l, float $base) => $l['currency'] ? [
            'fx_currency' => $l['currency'],
            'fx_rate'     => $l['rate'],
            'fx_amount'   => $l['applied'] > 0 ? round($l['fx_applied'] * $base / $l['applied'], 2) : 0.0,
        ] : [];

        foreach ($lines as $i => $l) {
            $tipPart = $tips[$i];
            $salePart = round($l['applied'] - $tipPart, 2);
            $saleFx = $fx($l, $salePart);
            // La parte de propina se lleva el resto exacto en su moneda.
            $tipFx = $l['currency'] ? ['fx_amount' => round($l['fx_applied'] - ($saleFx['fx_amount'] ?? 0), 2)] + $saleFx : [];

            $movement = $salePart > 0 ? $move([
                'type' => 'ingreso', 'amount' => $salePart, 'concept' => 'Venta ' . $number, 'payment_method' => $l['method'],
            ] + $saleFx) : null;
            if ($tipPart > 0) {
                $move(['type' => 'ingreso', 'amount' => $tipPart, 'concept' => 'Propina venta ' . $number, 'category' => 'Propinas', 'payment_method' => $l['method']] + $tipFx);
            }

            SalePayment::create([
                'company_id'       => $sale->company_id,
                'sale_id'          => $sale->id,
                'kind'             => SalePayment::KIND_PAYMENT,
                'payment_method'   => $l['method'],
                'amount'           => $l['applied'],
                'tip'              => $tipPart,
                'tendered'         => $l['base'],
                'fx_currency'      => $l['currency'],
                'fx_rate'          => $l['rate'],
                'fx_amount'        => $l['currency'] ? $l['fx_applied'] : null,
                'fx_tendered'      => $l['currency'] ? $l['amount'] : null,
                'cash_movement_id' => $movement?->id,
            ]);
        }

        if ($plan['change'] <= 0 || !$plan['change_method']) {
            return;
        }

        $change = (float) $plan['change'];
        $changeFx = $plan['change_currency'] ? [
            'fx_currency' => $plan['change_currency'],
            'fx_rate'     => \App\Models\ExchangeRate::forDay($sale->company_id, $plan['change_currency'])?->rate,
            'fx_amount'   => $plan['change_amount'],
        ] : [];

        SalePayment::create([
            'company_id'     => $sale->company_id,
            'sale_id'        => $sale->id,
            'kind'           => SalePayment::KIND_CHANGE,
            'payment_method' => $plan['change_method'],
            'amount'         => $change,
        ] + $changeFx);

        // Vuelto en la misma forma del pago: ya está descontado. En otra: cambio de moneda.
        $cashLines = array_filter($lines, fn ($l) => $l['cash']);
        $donor = end($cashLines);
        if (!$session || !$donor || $donor['method'] === $plan['change_method']) {
            return;
        }

        $donorFx = $donor['currency'] ? [
            'fx_currency' => $donor['currency'],
            'fx_rate'     => $donor['rate'],
            'fx_amount'   => round($donor['amount'] - $donor['fx_applied'], 2),
        ] : [];
        $concept = 'Vuelto venta ' . $number . ' (cambio de moneda)';
        $move(['type' => 'ingreso', 'amount' => $change, 'concept' => $concept, 'category' => \App\Models\CashMovement::CATEGORY_TRANSFER, 'payment_method' => $donor['method']] + $donorFx);
        $move(['type' => 'egreso', 'amount' => $change, 'concept' => $concept, 'category' => \App\Models\CashMovement::CATEGORY_TRANSFER, 'payment_method' => $plan['change_method']] + $changeFx);
    }

    protected function lineName(array $line): ?string
    {
        return match (true) {
            (bool) $line['product_id']         => Product::find($line['product_id'])?->name,
            (bool) $line['membership_plan_id'] => 'Membresía ' . MembershipPlan::withoutGlobalScopes()->find($line['membership_plan_id'])?->name,
            (bool) $line['service_package_id'] => 'Paquete ' . ServicePackage::withoutGlobalScopes()->find($line['service_package_id'])?->name,
            (bool) $line['service_id']         => \App\Models\Service::find($line['service_id'])?->name,
            default                            => null,
        };
    }

    /** La cotización de origen solo se enlaza si es de la empresa y sigue sin convertir ni anular. */
    /**
     * Liga las citas cobradas a la venta y las deja «Completada». Deben ser de la
     * empresa y del mismo cliente, y no estar cobradas, canceladas ni ausentes.
     * @throws \DomainException
     */
    protected function linkAppointments(Sale $sale, array $ids): void
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if (!$ids) {
            return;
        }

        $appointments = Appointment::withoutGlobalScopes()->with('sale')->where('company_id', $sale->company_id)
            ->whereKey($ids)->whereNull('deleted_at')->lockForUpdate()->get();
        if ($appointments->count() !== count($ids)) {
            throw new \DomainException('Una de las citas que se cobran ya no existe.');
        }

        foreach ($appointments as $a) {
            $when = $a->starts_at->format('d/m H:i');
            if ($a->sale_id) {
                throw new \DomainException("La cita del {$when} ya se cobró en la venta " . ($a->sale?->sale_number ?? '#' . $a->sale_id) . '.');
            }
            if (in_array($a->status, ['cancelada', 'no_show'], true)) {
                throw new \DomainException("La cita del {$when} está " . mb_strtolower($a->statusLabel()) . ': no se puede cobrar.');
            }
            if ($a->client_id && (int) $sale->client_id !== (int) $a->client_id) {
                throw new \DomainException("La cita del {$when} es de otro cliente: cóbrala a su nombre.");
            }
        }

        Appointment::withoutGlobalScopes()->whereKey($appointments->pluck('id'))->update(['sale_id' => $sale->id, 'status' => 'completada']);
    }

    protected function convertibleQuoteId($quoteId, int $companyId): ?int
    {
        if (!$quoteId) {
            return null;
        }

        $quote = Quote::withoutGlobalScopes()->where('company_id', $companyId)->whereKey($quoteId)->lockForUpdate()->first();

        return $quote && $quote->canConvert() ? $quote->id : null;
    }

    protected function nextSaleNumber(int $companyId): string
    {
        $count = Sale::withTrashed()->where('company_id', $companyId)->count() + 1;

        return CompanySetting::current($companyId)->folio($count);
    }
}
