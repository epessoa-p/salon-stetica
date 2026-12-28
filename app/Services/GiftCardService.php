<?php

namespace App\Services;

use App\Models\CashMovement;
use App\Models\CashSession;
use App\Models\GiftCard;
use App\Models\GiftCardBatch;
use App\Models\GiftCardMovement;
use App\Models\Sale;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * Gift cards: dinero cobrado por adelantado. Al venderla entra a la caja (o a
 * una cuenta) como ingreso «Gift cards», que NO es venta; al usarla paga parte
 * o todo de una venta sin volver a entrar dinero (como el saldo a favor).
 * El saldo es la suma de los movimientos; nunca se guarda un acumulado.
 */
class GiftCardService
{
    /** Categoría del ingreso (y de la devolución) en caja. */
    public const CATEGORY = 'Gift cards';

    /** Sin 0/O, 1/I/L: códigos que se dictan y se escriben sin confundirse. */
    protected const ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    public function __construct(protected AccountService $accounts, protected BranchResolver $branches)
    {
    }

    /**
     * Emite una gift card suelta: vendida (su cobro entra a la caja o a la
     * cuenta) o de cortesía (regalada por el salón, sin cobro).
     *
     * @param array $data amount, recipient_name, recipient_phone, sender_name, message, client_id,
     *                    expires_on, payment_method, courtesy (bool), courtesy_reason
     * @throws DomainException
     */
    public function issue(int $companyId, ?int $sessionId, ?int $accountId, array $data): GiftCard
    {
        return DB::transaction(function () use ($companyId, $sessionId, $accountId, $data) {
            $courtesy = !empty($data['courtesy']);
            $branchId = $this->branches->resolve($companyId, null, $sessionId, null, auth()->id());

            $card = GiftCard::create([
                'company_id'      => $companyId,
                'branch_id'       => $branchId,
                'code'            => $this->newCode($companyId),
                'amount'          => round((float) $data['amount'], 2),
                'recipient_name'  => $data['recipient_name'] ?? null,
                'recipient_phone' => $data['recipient_phone'] ?? null,
                'sender_name'     => $data['sender_name'] ?? null,
                'message'         => $data['message'] ?? null,
                'client_id'       => $data['client_id'] ?? null,
                'expires_on'      => $data['expires_on'] ?? null,
                'payment_method'  => $courtesy ? null : $data['payment_method'],
                'activated_at'    => now(),
                'activated_by'    => auth()->id(),
                'is_courtesy'     => $courtesy,
                'courtesy_reason' => $courtesy ? ($data['courtesy_reason'] ?? null) : null,
                'created_by'      => auth()->id(),
            ]);
            $this->fund($card, $sessionId, $accountId, $data);

            return $card;
        });
    }

    /**
     * Crea un lote de tarjetas para imprimir: todas «Sin activar», con el mismo
     * monto. No mueven dinero hasta que se activan.
     *
     * @param array $data name, quantity, amount, expiry_months (null = no vence)
     */
    public function createBatch(int $companyId, array $data): GiftCardBatch
    {
        return DB::transaction(function () use ($companyId, $data) {
            $batch = GiftCardBatch::create([
                'company_id'    => $companyId,
                'name'          => $data['name'],
                'quantity'      => (int) $data['quantity'],
                'amount'        => round((float) $data['amount'], 2),
                'expiry_months' => $data['expiry_months'] ?: null,
                'created_by'    => auth()->id(),
            ]);

            for ($i = 0; $i < $batch->quantity; $i++) {
                GiftCard::create([
                    'company_id' => $companyId,
                    'batch_id'   => $batch->id,
                    'code'       => $this->newCode($companyId),
                    'amount'     => $batch->amount,
                    'created_by' => auth()->id(),
                ]);
            }

            return $batch;
        });
    }

    /**
     * Activa una tarjeta de lote al venderla (entra su cobro) o regalarla
     * (cortesía, sin cobro). La vigencia del lote corre desde hoy.
     *
     * @param array $data payment_method, courtesy (bool), courtesy_reason, recipient_name,
     *                    recipient_phone, sender_name, message, client_id
     * @throws DomainException
     */
    public function activate(GiftCard $card, ?int $sessionId, ?int $accountId, array $data): GiftCard
    {
        return DB::transaction(function () use ($card, $sessionId, $accountId, $data) {
            // Bloqueada: dos personas no la activan (ni cobran) dos veces.
            $card = GiftCard::withoutGlobalScopes()->lockForUpdate()->findOrFail($card->id);
            if ($card->voided_at) {
                throw new DomainException('La gift card ' . $card->code . ' está anulada.');
            }
            if (!$card->isPending()) {
                throw new DomainException('La gift card ' . $card->code . ' ya está activada.');
            }

            $courtesy = !empty($data['courtesy']);
            $months = (int) ($card->batch?->expiry_months ?? 0);
            $card->update([
                'branch_id'       => $this->branches->resolve((int) $card->company_id, null, $sessionId, null, auth()->id()),
                'recipient_name'  => $data['recipient_name'] ?? null,
                'recipient_phone' => $data['recipient_phone'] ?? null,
                'sender_name'     => $data['sender_name'] ?? null,
                'message'         => $data['message'] ?? null,
                'client_id'       => $data['client_id'] ?? null,
                'expires_on'      => $months > 0 ? today()->addMonthsNoOverflow($months) : null,
                'payment_method'  => $courtesy ? null : $data['payment_method'],
                'activated_at'    => now(),
                'activated_by'    => auth()->id(),
                'is_courtesy'     => $courtesy,
                'courtesy_reason' => $courtesy ? ($data['courtesy_reason'] ?? null) : null,
            ]);
            $this->fund($card, $sessionId, $accountId, $data);

            return $card->fresh();
        });
    }

    /** Anula las tarjetas de un lote que siguen sin activar (perdidas, dañadas). Devuelve cuántas. */
    public function voidPending(GiftCardBatch $batch, string $reason): int
    {
        return GiftCard::withoutGlobalScopes()->where('batch_id', $batch->id)
            ->whereNull('activated_at')->whereNull('voided_at')
            ->update(['voided_at' => now(), 'voided_by' => auth()->id(), 'void_reason' => $reason, 'updated_at' => now()]);
    }

    /**
     * Le da su saldo a la tarjeta. Vendida: registra el cobro como ingreso
     * «Gift cards» (no es venta). Cortesía: sin dinero; lo que se pague con
     * ella cuenta como descuento en Ganancias.
     */
    protected function fund(GiftCard $card, ?int $sessionId, ?int $accountId, array $data): void
    {
        $courtesy = !empty($data['courtesy']);

        if (!$courtesy) {
            $movement = $this->accounts->receive((int) $card->company_id, $sessionId, $accountId, [
                'amount'         => (float) $card->amount,
                'concept'        => 'Gift card ' . $card->code,
                'category'       => self::CATEGORY,
                'payment_method' => $data['payment_method'],
                'reference'      => $card->code,
                'branch_id'      => $card->branch_id,
                'movement_date'  => today(),
            ]);
            $card->update(['cash_movement_id' => $movement->id]);
        }

        GiftCardMovement::create([
            'company_id'   => $card->company_id,
            'gift_card_id' => $card->id,
            'type'         => $courtesy ? 'courtesy' : 'issue',
            'amount'       => (float) $card->amount,
            'notes'        => $courtesy ? 'Cortesía: ' . ($data['courtesy_reason'] ?? '') : 'Venta de la gift card',
            'created_by'   => auth()->id(),
        ]);
    }

    /** Busca por código en la empresa (sin importar mayúsculas, espacios ni guiones). */
    public function find(int $companyId, ?string $code): ?GiftCard
    {
        $code = GiftCard::normalizeCode($code);
        if ($code === '') {
            return null;
        }

        return GiftCard::withoutGlobalScopes()->where('company_id', $companyId)->where('code', $code)->first();
    }

    /** Lo pagado con la gift card en una venta. */
    public function useInSale(Sale $sale, GiftCard $card, float $amount): void
    {
        GiftCardMovement::create([
            'company_id'   => $sale->company_id,
            'gift_card_id' => $card->id,
            'sale_id'      => $sale->id,
            'type'         => 'use',
            'amount'       => -round($amount, 2),
            'notes'        => 'Pago de la venta ' . $sale->sale_number,
            'created_by'   => auth()->id(),
        ]);
    }

    /** Anulación de la venta: lo usado vuelve a la gift card. Idempotente. */
    public function reverseForVoidedSale(Sale $sale): float
    {
        $rows = GiftCardMovement::withoutGlobalScopes()->where('sale_id', $sale->id);
        $used = -1 * (float) (clone $rows)->where('type', 'use')->sum('amount');
        $reversed = (clone $rows)->where('type', 'reverse')->exists();
        $cardId = (clone $rows)->where('type', 'use')->value('gift_card_id');

        if ($used <= 0 || $reversed || !$cardId) {
            return 0.0;
        }

        GiftCardMovement::create([
            'company_id'   => $sale->company_id,
            'gift_card_id' => $cardId,
            'sale_id'      => $sale->id,
            'type'         => 'reverse',
            'amount'       => round($used, 2),
            'notes'        => 'Anulación de la venta ' . $sale->sale_number,
            'created_by'   => auth()->id(),
        ]);

        return round($used, 2);
    }

    /**
     * Anula una gift card que no se usó: devuelve su cobro. Si la caja en que
     * se cobró sigue abierta (o fue a una cuenta) el ingreso se anula; si ya
     * cerró, sale el dinero como egreso en una caja abierta, sin tocar el
     * arqueo del turno cerrado.
     *
     * @throws DomainException
     */
    public function void(GiftCard $card, string $reason): void
    {
        if ($card->voided_at) {
            throw new DomainException('La gift card ya está anulada.');
        }
        if ($card->hasUses()) {
            throw new DomainException('La gift card ya se usó en una venta: no se puede anular.');
        }

        DB::transaction(function () use ($card, $reason) {
            $balance = $card->balance();
            $income = $card->cash_movement_id ? CashMovement::withoutGlobalScopes()->find($card->cash_movement_id) : null;

            if ($income) {
                $sessionOpen = $income->cash_session_id
                    && CashSession::whereKey($income->cash_session_id)->where('status', 'open')->exists();

                if ($income->financial_account_id || $sessionOpen || !$income->cash_session_id) {
                    $this->accounts->voidCashMovement($income->id);
                } else {
                    $companyId = (int) $card->company_id;
                    $open = CashSession::where('status', 'open')
                        ->whereHas('register', fn ($q) => $q->withoutGlobalScopes()->where('company_id', $companyId))->first();
                    if (!$open) {
                        throw new DomainException('La caja en que se cobró ya cerró: abre un turno para devolver ahí el dinero.');
                    }
                    $this->accounts->spend($companyId, $open->id, null, [
                        'amount'         => (float) $income->amount,
                        'concept'        => 'Devolución gift card ' . $card->code,
                        'category'       => self::CATEGORY,
                        'payment_method' => $income->payment_method ?: 'efectivo',
                        'reference'      => $card->code,
                        'branch_id'      => $income->branch_id,
                        'movement_date'  => today(),
                    ]);
                }
            }

            if ($balance > 0) {
                GiftCardMovement::create([
                    'company_id'   => $card->company_id,
                    'gift_card_id' => $card->id,
                    'type'         => 'void',
                    'amount'       => -$balance,
                    'notes'        => 'Anulada: ' . $reason,
                    'created_by'   => auth()->id(),
                ]);
            }

            $card->update(['voided_at' => now(), 'voided_by' => auth()->id(), 'void_reason' => $reason]);
        });
    }

    /** Código nuevo GC-XXXX-XXXX que no existe en la empresa. */
    public function newCode(int $companyId): string
    {
        do {
            $part = fn () => collect(range(1, 4))->map(fn () => self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)])->implode('');
            $code = 'GC-' . $part() . '-' . $part();
        } while (GiftCard::withoutGlobalScopes()->where('company_id', $companyId)->where('code', $code)->exists());

        return $code;
    }

    /**
     * Datos para dibujar la tarjeta como imagen y compartirla (web y app).
     * Solo para una gift card que se puede usar; si no, null.
     */
    public function shareData(GiftCard $card): ?array
    {
        if ($card->status() !== 'active') {
            return null;
        }
        $company = $card->company;
        $setting = \App\Models\CompanySetting::current($card->company_id);
        $money = $setting->money($card->amount);

        return [
            'code'      => $card->code,
            'salon'     => $company->name,
            'amount'    => $money,
            'recipient' => $card->recipient_name,
            'sender'    => $card->sender_name,
            'message'   => $card->message,
            'expires'   => $card->expires_on ? 'Válida hasta ' . $card->expires_on->format('d/m/Y') : 'Sin vencimiento',
            'qr'        => app(QrService::class)->dataUri($card->code),
            'logo'      => $this->logoDataUri($company->logo),
            'text'      => $this->whatsappText($card, $company->name, $money),
        ];
    }

    /** Logo como data URI (el canvas no puede exportar imágenes de otro origen). Sin logo o más pesado de lo que se deja subir (2 MB): null. */
    protected function logoDataUri(?string $path): ?string
    {
        $disk = \Illuminate\Support\Facades\Storage::disk('public');
        if (!$path || !$disk->exists($path) || $disk->size($path) > 2.5 * 1024 * 1024) {
            return null;
        }
        $mime = $disk->mimeType($path) ?: 'image/png';

        return str_starts_with($mime, 'image/') ? 'data:' . $mime . ';base64,' . base64_encode($disk->get($path)) : null;
    }

    /**
     * Texto para enviar la gift card por WhatsApp. Si se puede usar, lleva el
     * enlace a su página pública: WhatsApp muestra la tarjeta como vista previa.
     */
    public function whatsappText(GiftCard $card, string $salon, string $money): string
    {
        $lines = [
            '🎁 *Gift card de ' . $salon . '*',
            $card->recipient_name ? 'Para: ' . $card->recipient_name : null,
            $card->sender_name ? 'De: ' . $card->sender_name : null,
            $card->message ? '"' . $card->message . '"' : null,
            '',
            'Monto: *' . $money . '*',
            'Código: *' . $card->code . '*',
            $card->expires_on ? 'Válida hasta el ' . $card->expires_on->format('d/m/Y') : 'Sin vencimiento',
            '',
            'Preséntala al pagar en el salón.',
            $card->status() === 'active' ? 'Mira tu tarjeta: ' . $card->publicUrl() : null,
        ];

        return implode("\n", array_filter($lines, fn ($l) => $l !== null));
    }
}
