<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Models\Caja;
use App\Models\CashMovement;
use App\Models\CashSession;
use App\Models\PaymentMethod;
use Illuminate\Http\Request;

class CashSessionController extends Controller
{
    /** Listado de sesiones (arqueos) de la empresa. */
    public function index(Request $request)
    {
        $companyId = $this->companyId();
        if (!$companyId) {
            return view('finance.cash_sessions.index', ['sessions' => null, 'noCompany' => true]);
        }

        // Sucursal elegida: los turnos de sus cajas.
        $branchId = \App\Support\BranchFilter::current($request, $companyId);

        $sessions = CashSession::with(['register.branch', 'movements'])
            ->whereHas('register', fn ($q) => $q->where('company_id', $companyId)->when($branchId, fn ($r) => $r->where('branch_id', $branchId)))
            ->latest('opened_at')
            ->paginate(15)->withQueryString();

        return view('finance.cash_sessions.index', [
            'sessions'  => $sessions,
            'noCompany' => false,
            'branches'  => \App\Support\BranchFilter::options($companyId),
            'branchId'  => $branchId,
        ]);
    }

    /** Formulario de apertura de caja. */
    public function create()
    {
        $companyId = $this->companyId();
        if (!$companyId) {
            return redirect()->route('cash-sessions.index');
        }

        return view('finance.cash_sessions.create', [
            'registers' => Caja::where('company_id', $companyId)->where('active', true)
                ->when(\App\Support\BranchFilter::locked($companyId), fn ($q, $b) => $q->where('branch_id', $b))->orderBy('name')->get(),
            'openRegisterIds' => $this->openRegisterIds($companyId),
            // Monedas adicionales que se cobran en efectivo: se abre con un fondo de cada una.
            'drawerCurrencies' => CashSession::drawerCurrenciesFor($companyId),
        ]);
    }

    /** Abre una sesión de caja. */
    public function store(Request $request)
    {
        $companyId = $this->companyId();
        if (!$companyId) {
            return back()->withErrors(['error' => 'Debes operar dentro de una empresa.']);
        }

        $validated = $request->validate([
            'cash_register_id' => ['required', 'exists:cash_registers,id'],
            'opening_amount'   => ['required', 'numeric', 'min:0'],
            'opening_amounts'  => ['nullable', 'array'],
            'opening_amounts.*' => ['nullable', 'numeric', 'min:0'],
            'notes'            => ['nullable', 'string'],
        ]);

        $register = Caja::where('id', $validated['cash_register_id'])->where('company_id', $companyId)
            ->when(\App\Support\BranchFilter::locked($companyId), fn ($q, $b) => $q->where('branch_id', $b))->firstOrFail();

        // No permitir dos sesiones abiertas en la misma caja.
        if (CashSession::where('cash_register_id', $register->id)->where('status', 'open')->exists()) {
            return back()->withInput()->withErrors(['cash_register_id' => 'Esta caja ya tiene una sesión abierta.']);
        }

        $session = CashSession::create([
            'cash_register_id' => $register->id,
            'personal_id'      => auth()->user()->personal?->id,
            'opening_amount'   => $validated['opening_amount'],
            'opening_amounts'  => self::openingAmounts($companyId, $validated['opening_amounts'] ?? []),
            'status'           => 'open',
            'opened_at'        => now(),
            'notes'            => $validated['notes'] ?? null,
            'opened_by'        => auth()->id(),
        ]);

        return redirect()->route('cash-sessions.show', $session)->with('success', 'Caja abierta correctamente.');
    }

    /** Detalle de la sesión: movimientos, saldo esperado y arqueo. */
    public function show(CashSession $cashSession)
    {
        $this->authorizeSession($cashSession);
        $cashSession->load(['register', 'movements' => fn ($q) => $q->latest('id'), 'sales']);

        return view('finance.cash_sessions.show', ['session' => $cashSession]);
    }

    /** Registra un movimiento manual (ingreso/egreso). */
    public function addMovement(Request $request, CashSession $cashSession)
    {
        $this->authorizeSession($cashSession);

        if (!$cashSession->isOpen()) {
            return back()->withErrors(['error' => 'La caja está cerrada.']);
        }

        $validated = $request->validate([
            'type'           => ['required', 'in:ingreso,egreso'],
            'amount'         => ['required', 'numeric', 'min:0.01'],
            'concept'        => ['required', 'string', 'max:255'],
            'payment_method' => ['nullable', 'string', 'max:30', 'in:' . implode(',', array_keys(PaymentMethod::optionsFor()))],
        ]);

        $cashSession->movements()->create([
            'type'           => $validated['type'],
            'amount'         => $validated['amount'],
            'concept'        => $validated['concept'],
            'payment_method' => $validated['payment_method'] ?? PaymentMethod::defaultCodeFor(),
            'created_by'     => auth()->id(),
        ]);

        return back()->with('success', 'Movimiento registrado.');
    }

    /** Cierra la caja (arqueo): compara lo contado con lo esperado. */
    public function close(Request $request, CashSession $cashSession)
    {
        $this->authorizeSession($cashSession);

        if (!$cashSession->isOpen()) {
            return back()->withErrors(['error' => 'La caja ya está cerrada.']);
        }

        $setting = \App\Models\CompanySetting::current($cashSession->register->company_id);
        $byCount = $setting->countsByDenomination() && $request->has('count');

        $validated = $request->validate([
            'closing_amount' => [$byCount ? 'nullable' : 'required', 'numeric', 'min:0'],
            'count'          => ['nullable', 'array'],
            'foreign'        => ['nullable', 'array'],
            'foreign.*'      => ['required', 'numeric', 'min:0'],
            'notes'          => ['nullable', 'string'],
        ], [
            'closing_amount.required' => 'Indica cuánto efectivo contaste.',
            'foreign.*.required'      => 'Indica cuánto contaste de cada moneda.',
        ]);

        // Cada moneda adicional del cajón se cuenta aparte.
        $foreign = [];
        foreach (array_keys($cashSession->foreignCash()) as $c) {
            if (!isset($validated['foreign'][$c])) {
                return back()->withInput()->withErrors(['foreign' => 'Indica cuánto contaste en ' . $c . '.']);
            }
            $foreign[$c] = ['counted' => (float) $validated['foreign'][$c]];
        }

        // Por billetes y monedas el total sale del conteo, no de lo que diga el formulario.
        [$counted, $count] = $byCount
            ? $setting->countTotal(collect($validated['count'] ?? [])->map(fn ($qty, $value) => ['value' => $value, 'qty' => $qty === null || $qty === '' ? 0 : $qty])->values()->all())
            : [(float) $validated['closing_amount'], null];

        if (!\App\Models\CashSession::closeWithCount($cashSession->id, $counted, $validated['notes'] ?? null, $count, $foreign)) {
            return back()->withErrors(['error' => 'La caja ya está cerrada.']);
        }

        return redirect()->route('cash-sessions.show', $cashSession)->with('success', 'Caja cerrada. Arqueo registrado.');
    }

    // ---- Helpers ----

    /** Fondo de cada moneda adicional que se cobra en efectivo (las demás se ignoran). Null si no hay ninguna. */
    public static function openingAmounts(int $companyId, array $input): ?array
    {
        $out = [];
        foreach (array_keys(CashSession::drawerCurrenciesFor($companyId)) as $c) {
            $out[$c] = round((float) ($input[$c] ?? 0), 2);
        }

        return $out ?: null;
    }

    protected function companyId(): ?int
    {
        return auth()->user()->getCurrentCompany()?->id;
    }

    protected function openRegisterIds(int $companyId): array
    {
        return CashSession::where('status', 'open')
            ->whereHas('register', fn ($q) => $q->where('company_id', $companyId))
            ->pluck('cash_register_id')
            ->all();
    }

    protected function authorizeSession(CashSession $session): void
    {
        $companyId = $this->companyId();
        if (!$session->register || $session->register->company_id !== $companyId) {
            abort(403);
        }
    }
}
