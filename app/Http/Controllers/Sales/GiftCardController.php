<?php

namespace App\Http\Controllers\Sales;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Scheduling\AppointmentController;
use App\Models\Client;
use App\Models\CompanySetting;
use App\Models\GiftCard;
use App\Models\GiftCardBatch;
use App\Models\PaymentMethod;
use App\Services\AccountService;
use App\Services\GiftCardService;
use App\Services\QrService;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Gift cards: se venden aquí (el cobro entra a caja o a una cuenta como
 * ingreso, no como venta) y se usan con su código en el punto de venta.
 */
class GiftCardController extends Controller
{
    public function __construct(protected GiftCardService $giftCards, protected AccountService $accounts)
    {
    }

    public function index(Request $request)
    {
        $user = auth()->user();
        $companyId = $this->companyId();
        if (!$companyId && !$user->is_super_admin) {
            return view('sales.gift_cards.index', ['noCompany' => true]);
        }

        $q = trim((string) $request->input('q'));
        $status = (string) $request->input('status');
        $batch = $request->integer('batch') ? GiftCardBatch::when($companyId, fn ($w) => $w->where('company_id', $companyId))->find($request->integer('batch')) : null;

        // Código exacto (escrito o leído del QR): directo a su ficha, para activarla o consultarla.
        if ($q !== '' && $companyId && ($exact = $this->giftCards->find($companyId, $q))) {
            return redirect()->route('gift-cards.show', $exact);
        }

        $query = GiftCard::withBalance()->with(['company', 'client'])
            ->when($companyId, fn ($w) => $w->where('company_id', $companyId))
            ->when($q !== '', function ($w) use ($q) {
                $code = GiftCard::normalizeCode($q);
                $w->where(fn ($s) => $s->where('code', 'like', "%{$code}%")
                    ->orWhere('recipient_name', 'like', "%{$q}%")->orWhere('sender_name', 'like', "%{$q}%")
                    ->orWhere('recipient_phone', 'like', "%{$q}%"));
            })
            ->when($batch, fn ($w) => $w->where('batch_id', $batch->id))
            ->latest('id');

        // El estado depende del saldo: se filtra sobre la suma de movimientos.
        $balance = '(SELECT COALESCE(SUM(m.amount), 0) FROM gift_card_movements m WHERE m.gift_card_id = gift_cards.id)';
        $activated = fn ($w) => $w->where(fn ($a) => $a->whereNull('batch_id')->orWhereNotNull('activated_at'));
        match ($status) {
            'pending' => $query->whereNull('voided_at')->whereNotNull('batch_id')->whereNull('activated_at'),
            'active'  => $query->whereNull('voided_at')->whereRaw("$balance > 0")->where(fn ($w) => $w->whereNull('expires_on')->orWhere('expires_on', '>=', today())),
            'used'    => $query->whereNull('voided_at')->where($activated)->whereRaw("$balance <= 0"),
            'expired' => $query->whereNull('voided_at')->whereRaw("$balance > 0")->where('expires_on', '<', today()),
            'voided'  => $query->whereNotNull('voided_at'),
            default   => null,
        };

        // Lo vendido, lo regalado y lo que queda por usar (sin anuladas ni tarjetas sin activar).
        $live = fn () => GiftCard::where('company_id', $companyId)->whereNull('voided_at')->where($activated);
        $totals = $companyId ? [
            'sold'        => (float) $live()->where('is_courtesy', false)->sum('amount'),
            'courtesy'    => (float) $live()->where('is_courtesy', true)->sum('amount'),
            'pending'     => GiftCard::where('company_id', $companyId)->whereNull('voided_at')->whereNotNull('batch_id')->whereNull('activated_at')->count(),
            'outstanding' => (float) \App\Models\GiftCardMovement::where('company_id', $companyId)
                ->whereHas('giftCard', fn ($w) => $w->whereNull('voided_at')->where(fn ($e) => $e->whereNull('expires_on')->orWhere('expires_on', '>=', today())))
                ->sum('amount'),
        ] : null;

        return view('sales.gift_cards.index', [
            'noCompany' => false,
            'cards'     => $query->paginate(25)->withQueryString(),
            'filters'   => compact('q', 'status'),
            'batch'     => $batch,
            'totals'    => $totals,
            'setting'   => CompanySetting::current($companyId),
            'showCompany' => $user->is_super_admin && !$companyId,
        ]);
    }

    public function create()
    {
        $companyId = $this->companyId();
        if (!$companyId) {
            return redirect()->route('gift-cards.index');
        }
        $setting = CompanySetting::current($companyId);

        return view('sales.gift_cards.create', [
            'setting'  => $setting,
            'amounts'  => $setting->giftCardAmounts(),
            'expiry'   => $setting->giftCardExpiry(),
            'methods'  => PaymentMethod::optionsFor($companyId),
            'defaultMethod' => PaymentMethod::defaultCodeFor($companyId),
            'sources'  => $this->accounts->sourceOptions($companyId),
            'canCourtesy' => $this->can('gift-cards.courtesy'),
        ]);
    }

    public function store(Request $request)
    {
        $companyId = $this->companyId();
        abort_unless($companyId, 403);

        $data = $request->validate([
            'amount'          => ['required', 'numeric', 'min:1', 'max:999999', new \App\Rules\AmountStep()],
            'recipient_name'  => ['nullable', 'string', 'max:150'],
            'recipient_phone' => ['nullable', 'string', 'max:30'],
            'sender_name'     => ['nullable', 'string', 'max:150'],
            'message'         => ['nullable', 'string', 'max:500'],
            'client_id'       => ['nullable', Rule::exists('clients', 'id')->where('company_id', $companyId)],
            'no_expiry'       => ['nullable', 'boolean'],
            'expires_on'      => ['nullable', 'date', 'after_or_equal:today', 'required_unless:no_expiry,1'],
            'courtesy'        => ['nullable', 'boolean'],
            'courtesy_reason' => ['nullable', 'required_if:courtesy,1', 'string', 'max:255'],
            'payment_method'  => ['exclude_if:courtesy,1', 'required', 'string', Rule::in(array_keys(PaymentMethod::optionsFor($companyId)))],
        ], [
            'courtesy_reason.required_if' => 'Indica el motivo de la cortesía (por ejemplo, premio de un sorteo).',
            'expires_on.required_unless' => 'Indica hasta cuándo vale la gift card o marca «No vence».',
            'expires_on.after_or_equal'  => 'El vencimiento no puede ser anterior a hoy.',
        ]);
        $data['expires_on'] = $request->boolean('no_expiry') ? null : $data['expires_on'];
        $data['courtesy'] = $request->boolean('courtesy');
        abort_if($data['courtesy'] && !$this->can('gift-cards.courtesy'), 403, 'No tienes permiso para regalar gift cards.');

        try {
            [$sessionId, $accountId] = $data['courtesy'] ? [null, null] : $this->accounts->sourceFromRequest($request, $companyId);
            $card = $this->giftCards->issue($companyId, $sessionId, $accountId, $data);
        } catch (DomainException $e) {
            return back()->withInput()->withErrors(['error' => $e->getMessage()]);
        }

        return redirect()->route('gift-cards.show', $card)->with('success', 'Gift card ' . $card->code . ($data['courtesy'] ? ' emitida como cortesía' : ' vendida') . '. Imprímela o envíala por WhatsApp.');
    }

    public function show(GiftCard $giftCard)
    {
        $this->authorizeCard($giftCard);
        $giftCard->load(['client', 'creator', 'batch', 'movements.sale', 'movements.creator']);
        $setting = CompanySetting::current($giftCard->company_id);
        $company = $giftCard->company;

        return view('sales.gift_cards.show', [
            'card'     => $giftCard,
            'setting'  => $setting,
            'company'  => $company,
            'whatsapp' => $this->whatsappUrl($giftCard, $company->name, $setting),
            // Para «Compartir imagen»: la tarjeta se dibuja en el navegador con estos datos.
            'share'    => $this->giftCards->shareData($giftCard),
            'canVoid'  => !$giftCard->voided_at && !$giftCard->hasUses() && $this->can('gift-cards.delete'),
            // Tarjeta de lote sin activar: el formulario para venderla o regalarla.
            'activation' => $giftCard->status() === 'pending' && $this->can('gift-cards.create') && $giftCard->company_id === $this->companyId() ? [
                'methods'       => PaymentMethod::optionsFor($giftCard->company_id),
                'defaultMethod' => PaymentMethod::defaultCodeFor($giftCard->company_id),
                'sources'       => $this->accounts->sourceOptions($giftCard->company_id),
                'canCourtesy'   => $this->can('gift-cards.courtesy'),
            ] : null,
        ]);
    }

    /** Tarjeta para imprimir o guardar como imagen. */
    public function print(GiftCard $giftCard, QrService $qr)
    {
        $this->authorizeCard($giftCard);
        $setting = CompanySetting::current($giftCard->company_id);

        return view('sales.gift_cards.print', [
            'card'    => $giftCard,
            'setting' => $setting,
            'company' => $giftCard->company,
            'qr'      => $qr->dataUri($giftCard->code),
        ]);
    }

    /** Activa una tarjeta de lote: vendida (entra su cobro) o de cortesía. */
    public function activate(Request $request, GiftCard $giftCard)
    {
        $this->authorizeCard($giftCard);
        $companyId = (int) $giftCard->company_id;
        abort_unless($companyId === $this->companyId(), 403);

        $data = $request->validate([
            'recipient_name'  => ['nullable', 'string', 'max:150'],
            'recipient_phone' => ['nullable', 'string', 'max:30'],
            'sender_name'     => ['nullable', 'string', 'max:150'],
            'message'         => ['nullable', 'string', 'max:500'],
            'client_id'       => ['nullable', Rule::exists('clients', 'id')->where('company_id', $companyId)],
            'courtesy'        => ['nullable', 'boolean'],
            'courtesy_reason' => ['nullable', 'required_if:courtesy,1', 'string', 'max:255'],
            'payment_method'  => ['exclude_if:courtesy,1', 'required', 'string', Rule::in(array_keys(PaymentMethod::optionsFor($companyId)))],
        ], [
            'courtesy_reason.required_if' => 'Indica el motivo de la cortesía (por ejemplo, premio de un sorteo).',
        ]);
        $data['courtesy'] = $request->boolean('courtesy');
        abort_if($data['courtesy'] && !$this->can('gift-cards.courtesy'), 403, 'No tienes permiso para regalar gift cards.');

        try {
            [$sessionId, $accountId] = $data['courtesy'] ? [null, null] : $this->accounts->sourceFromRequest($request, $companyId);
            $card = $this->giftCards->activate($giftCard, $sessionId, $accountId, $data);
        } catch (DomainException $e) {
            return back()->withInput()->withErrors(['error' => $e->getMessage()]);
        }

        return redirect()->route('gift-cards.show', $card)->with('success', 'Gift card ' . $card->code . ($data['courtesy'] ? ' activada como cortesía.' : ' vendida y activada.') . ' Ya se puede usar para pagar.');
    }

    // ---- Lotes (tarjetas impresas por adelantado) ----

    public function batches()
    {
        $companyId = $this->companyId();
        if (!$companyId) {
            return redirect()->route('gift-cards.index');
        }
        $count = fn (string $where) => "(SELECT COUNT(*) FROM gift_cards g WHERE g.batch_id = gift_card_batches.id AND $where)";

        $batches = GiftCardBatch::where('company_id', $companyId)
            ->select('gift_card_batches.*')
            ->selectRaw($count('g.voided_at IS NULL AND g.activated_at IS NULL') . ' as pending_count')
            ->selectRaw($count('g.voided_at IS NULL AND g.activated_at IS NOT NULL AND g.is_courtesy = 0') . ' as sold_count')
            ->selectRaw($count('g.voided_at IS NULL AND g.activated_at IS NOT NULL AND g.is_courtesy = 1') . ' as courtesy_count')
            ->selectRaw($count('g.voided_at IS NOT NULL') . ' as voided_count')
            ->with('creator')->latest('id')->paginate(25);

        return view('sales.gift_cards.batches', [
            'batches' => $batches,
            'setting' => CompanySetting::current($companyId),
            'canVoid' => $this->can('gift-cards.delete'),
        ]);
    }

    public function batchCreate()
    {
        $companyId = $this->companyId();
        if (!$companyId) {
            return redirect()->route('gift-cards.index');
        }
        $setting = CompanySetting::current($companyId);

        return view('sales.gift_cards.batch_create', [
            'setting' => $setting,
            'amounts' => $setting->giftCardAmounts(),
            'months'  => (int) $setting->gift_card_months,
        ]);
    }

    public function batchStore(Request $request)
    {
        $companyId = $this->companyId();
        abort_unless($companyId, 403);

        $data = $request->validate([
            'name'          => ['required', 'string', 'max:100'],
            'quantity'      => ['required', 'integer', 'min:1', 'max:' . GiftCardBatch::MAX_QUANTITY],
            'amount'        => ['required', 'numeric', 'min:1', 'max:999999', new \App\Rules\AmountStep()],
            'no_expiry'     => ['nullable', 'boolean'],
            'expiry_months' => ['nullable', 'integer', 'min:1', 'max:120', 'required_unless:no_expiry,1'],
        ], [
            'quantity.max'                  => 'Como máximo ' . GiftCardBatch::MAX_QUANTITY . ' tarjetas por lote.',
            'expiry_months.required_unless' => 'Indica cuántos meses vale desde que se vende, o marca «No vence».',
        ]);
        $data['expiry_months'] = $request->boolean('no_expiry') ? null : $data['expiry_months'];

        $batch = $this->giftCards->createBatch($companyId, $data);

        return redirect()->route('gift-cards.batches.index')
            ->with('success', 'Lote «' . $batch->name . '» creado con ' . $batch->quantity . ' tarjetas sin activar. Imprímelas y actívalas al venderlas.')
            ->with('print_batch', $batch->id);
    }

    /** Hoja A4 con 10 tarjetas tamaño tarjeta de crédito para recortar. */
    public function batchPrint(Request $request, GiftCardBatch $batch, QrService $qr)
    {
        $this->authorizeBatch($batch);
        $onlyPending = $request->query('only', 'pending') === 'pending';
        $cards = $batch->cards()->whereNull('voided_at')
            ->when($onlyPending, fn ($q) => $q->whereNull('activated_at'))->get();

        return view('sales.gift_cards.batch_print', [
            'batch'       => $batch,
            'cards'       => $cards,
            'onlyPending' => $onlyPending,
            'setting'     => CompanySetting::current($batch->company_id),
            'company'     => $batch->company,
            'qr'          => fn (GiftCard $c) => $qr->dataUri($c->code, 240),
        ]);
    }

    public function batchVoidPending(Request $request, GiftCardBatch $batch)
    {
        $this->authorizeBatch($batch);
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']], ['reason.required' => 'Indica el motivo de la anulación.']);
        $n = $this->giftCards->voidPending($batch, $data['reason']);

        return redirect()->route('gift-cards.batches.index')->with('success', $n
            ? "Se anularon {$n} tarjetas sin activar del lote «{$batch->name}»: sus códigos ya no sirven."
            : "El lote «{$batch->name}» no tenía tarjetas sin activar.");
    }

    public function destroy(Request $request, GiftCard $giftCard)
    {
        $this->authorizeCard($giftCard);
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']], ['reason.required' => 'Indica el motivo de la anulación.']);

        try {
            $this->giftCards->void($giftCard, $data['reason']);
        } catch (DomainException $e) {
            return back()->withErrors(['error' => $e->getMessage()]);
        }

        return redirect()->route('gift-cards.show', $giftCard)->with('success', 'Gift card anulada y su cobro devuelto.');
    }

    /** Clientes para el buscador del formulario (mismo formato que en Agenda). */
    public function clients(Request $request)
    {
        $companyId = $this->companyId();
        if (!$companyId) {
            return response()->json([]);
        }
        $q = trim((string) $request->input('q'));

        return response()->json(Client::where('company_id', $companyId)->where('active', true)
            ->when($q !== '', fn ($w) => $w->where(fn ($s) => $s->where('full_name', 'like', "%{$q}%")
                ->orWhere('phone', 'like', "%{$q}%")->orWhere('id_number', 'like', "%{$q}%")))
            ->orderBy('full_name')->limit(30)->get(['id', 'full_name', 'phone', 'id_number'])
            ->map(fn ($c) => ['value' => (string) $c->id, 'text' => $c->full_name, 'sub' => AppointmentController::clientSub($c), 'phone' => $c->phone])->values());
    }

    // ---- Helpers ----

    protected function whatsappUrl(GiftCard $card, string $salon, CompanySetting $setting): string
    {
        // Sin teléfono, WhatsApp abre el texto para elegir a quién mandarlo.
        return app(\App\Services\MessageService::class)
            ->whatsappLink($card->recipient_phone, $this->giftCards->whatsappText($card, $salon, $setting->money($card->amount)));
    }

    protected function authorizeBatch(GiftCardBatch $batch): void
    {
        if (!auth()->user()->is_super_admin && (int) $batch->company_id !== $this->companyId()) {
            abort(403);
        }
    }

    protected function authorizeCard(GiftCard $card): void
    {
        $user = auth()->user();
        if (!$user->is_super_admin && $card->company_id !== $this->companyId()) {
            abort(403);
        }
    }

    protected function can(string $permission): bool
    {
        $user = auth()->user();

        return $user->is_super_admin || $user->hasPermissionInCompany($permission, $user->getCurrentCompany());
    }

    protected function companyId(): ?int
    {
        return auth()->user()->getCurrentCompany()?->id;
    }
}
