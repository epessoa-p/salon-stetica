<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\CompanySetting;
use App\Models\GiftCard;
use App\Models\GiftCardMovement;
use App\Models\PaymentMethod;
use App\Services\AccountService;
use App\Services\GiftCardService;
use DomainException;
use Illuminate\Validation\Rule;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Gift cards en la app: consulta por código (saldo, estado, vencimiento y usos)
 * y activación de las tarjetas impresas en lote (vendida o de cortesía).
 */
class GiftCardsController extends ApiController
{
    public function __construct(protected GiftCardService $giftCards, protected AccountService $accounts)
    {
    }

    public function lookup(Request $request): JsonResponse
    {
        if ($r = $this->planMissing('sales')) {
            return $r;
        }
        if (!$this->can('gift-cards.view') && !$this->can('sales.create')) {
            return $this->forbidden('No tienes permiso para consultar gift cards.');
        }

        $request->validate(['code' => ['required', 'string', 'max:20']]);
        $company = $this->company();
        $card = $this->giftCards->find($company->id, $request->input('code'));
        if (!$card) {
            return $this->fail(404, 'not_found', 'No existe una gift card con ese código.');
        }

        return response()->json($this->payload($card));
    }

    /** Activa una tarjeta de lote: vendida (entra su cobro a la caja o la cuenta) o de cortesía. */
    public function activate(Request $request, int $id): JsonResponse
    {
        if ($r = $this->planMissing('sales')) {
            return $r;
        }
        if (!$this->can('gift-cards.create')) {
            return $this->forbidden('No tienes permiso para activar gift cards.');
        }
        $companyId = $this->company()->id;
        $card = GiftCard::withoutGlobalScopes()->where('company_id', $companyId)->find($id);
        if (!$card) {
            return $this->fail(404, 'not_found', 'No existe esa gift card.');
        }

        // La app manda courtesy como booleano JSON: las reglas se arman según lo elegido.
        $courtesy = $request->boolean('courtesy');
        $data = $request->validate([
            'recipient_name'  => ['nullable', 'string', 'max:150'],
            'recipient_phone' => ['nullable', 'string', 'max:30'],
            'sender_name'     => ['nullable', 'string', 'max:150'],
            'message'         => ['nullable', 'string', 'max:500'],
            'courtesy_reason' => [$courtesy ? 'required' : 'nullable', 'string', 'max:255'],
        ] + ($courtesy ? [] : [
            'payment_method'  => ['required', 'string', Rule::in(array_keys(PaymentMethod::optionsFor($companyId)))],
        ]), [
            'courtesy_reason.required' => 'Indica el motivo de la cortesía (por ejemplo, premio de un sorteo).',
            'payment_method.required'  => 'Elige la forma de pago.',
        ]);
        $data['courtesy'] = $courtesy;
        if ($data['courtesy'] && !$this->can('gift-cards.courtesy')) {
            return $this->forbidden('No tienes permiso para regalar gift cards.');
        }

        try {
            [$sessionId, $accountId] = $data['courtesy'] ? [null, null] : $this->accounts->sourceFromRequest($request, $companyId);
            $card = $this->giftCards->activate($card, $sessionId, $accountId, $data);
        } catch (DomainException $e) {
            return $this->fail(422, 'invalid_operation', $e->getMessage());
        }

        return response()->json($this->payload($card));
    }

    /** La gift card como la muestra la app. */
    protected function payload(GiftCard $card): array
    {
        $setting = CompanySetting::current($card->company_id);
        $card->load(['movements.sale', 'batch']);

        return [
            'id'          => $card->id,
            'code'        => $card->code,
            'amount'      => (float) $card->amount,
            'balance'     => $card->balance(),
            'status'      => $card->status(),
            'status_label' => $card->statusLabel(),
            'expires_on'  => $card->expires_on?->toDateString(),
            'validity'    => $card->validityText(),
            'is_courtesy' => (bool) $card->is_courtesy,
            'recipient'   => $card->recipient_name,
            'sender'      => $card->sender_name,
            'message'     => $card->message,
            'currency'    => $setting->currency_symbol,
            'created_at'  => $card->created_at->toIso8601String(),
            // Para «Compartir imagen» (solo si se puede usar): QR y logo como data URI.
            'share'       => $this->giftCards->shareData($card),
            // Tarjeta de lote sin activar: lo que hace falta para venderla o regalarla.
            'activation'  => $card->status() === 'pending' && $this->can('gift-cards.create') ? $this->activationOptions($card) : null,
            'movements'   => $card->movements->map(fn (GiftCardMovement $m) => [
                'type'   => $m->type,
                'label'  => GiftCardMovement::TYPES[$m->type][0] ?? $m->type,
                'amount' => (float) $m->amount,
                'sale'   => $m->sale?->sale_number,
                'notes'  => $m->notes,
                'date'   => $m->created_at->toIso8601String(),
            ])->values(),
        ];
    }

    protected function activationOptions(GiftCard $card): array
    {
        $companyId = (int) $card->company_id;
        $sources = $this->accounts->sourceOptions($companyId);

        return [
            'batch'          => $card->batch?->name,
            'validity'       => $card->validityText(),
            'can_courtesy'   => $this->can('gift-cards.courtesy'),
            'currency'       => CompanySetting::current($companyId)->currency_symbol,
            'methods'        => collect(PaymentMethod::optionsFor($companyId))->map(fn ($label, $code) => ['code' => $code, 'label' => $label])->values(),
            'default_method' => PaymentMethod::defaultCodeFor($companyId),
            // Mismo formato que /finance/options (lo usa PaymentSourcePicker).
            'sessions'       => $sources['sessions']->map(fn ($s) => ['id' => $s->id, 'name' => $s->register?->name ?? 'Caja', 'expected' => round($s->expectedBalance(), 2)])->values(),
            'accounts'       => $sources['accounts']->map(function ($a) use ($companyId) {
                $rate = $a->currency ? \App\Models\ExchangeRate::forDay($companyId, $a->currency) : null;

                return [
                    'id' => $a->id, 'name' => $a->name,
                    'balance'      => $a->shownBalance(),
                    'balance_base' => round((float) $a->saldo, 2),
                    'currency'     => $a->currency,
                    'symbol'       => $a->symbol(),
                    'to_base'      => $rate ? $rate->toBase(1.0) : null,
                ];
            })->values(),
            'can_use_accounts' => $sources['canUseAccounts'],
        ];
    }
}
