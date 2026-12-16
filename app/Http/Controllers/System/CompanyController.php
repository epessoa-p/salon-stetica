<?php

namespace App\Http\Controllers\System;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreCompanyRequest;
use App\Models\Company;
use App\Models\CompanySetting;
use App\Models\FinancialAccount;
use App\Models\PaymentMethod;
use Illuminate\Validation\ValidationException;
use App\Models\Plan;
use App\Models\Subscription;
use App\Services\CompanyProvisioner;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class CompanyController extends Controller
{
    public function __construct()
    {
        $this->middleware('check-role:super_admin');
    }

    /**
     * Lista de empresas con lo más importante: suscripción, actividad y
     * usuarios. Se filtra por texto, estado de suscripción y actividad.
     */
    public function index(\Illuminate\Http\Request $request, \App\Services\CompanyActivity $activity)
    {
        $all = Company::with(['subscriptions' => fn ($q) => $q->with('plan')->latest('id')])->orderBy('name')->get();
        $info = $activity->summaries($all);

        $q = trim((string) $request->input('q'));
        $status = $request->input('estado');
        $level = $request->input('actividad');
        $sort = in_array($request->input('orden'), ['nombre', 'actividad', 'vence', 'alta'], true) ? $request->input('orden') : 'nombre';

        // Contadores de los filtros rápidos (sobre todas las empresas).
        $counts = [
            'levels'   => collect($info)->countBy('level')->all(),
            'expiring' => collect($info)->filter(fn ($i) => $i['days_left'] !== null && $i['days_left'] <= 7)->count(),
            'expired'  => collect($info)->filter(fn ($i) => in_array($i['status'], ['expired', 'grace'], true))->count(),
        ];

        $filtered = $all->filter(function (Company $c) use ($info, $q, $status, $level) {
            $i = $info[$c->id];
            if ($q !== '' && !str_contains(mb_strtolower($c->name . ' ' . $c->email . ' ' . $c->ruc . ' ' . $c->phone), mb_strtolower($q))) return false;
            if ($status === 'por_vencer') return $i['days_left'] !== null && $i['days_left'] <= 7;
            if ($status === 'vencidas') { if (!in_array($i['status'], ['expired', 'grace'], true)) return false; }
            elseif ($status && $i['status'] !== $status) return false;
            if ($level && $i['level'] !== $level) return false;

            return true;
        });

        $filtered = match ($sort) {
            'actividad' => $filtered->sortByDesc(fn ($c) => $info[$c->id]['last_activity']?->timestamp ?? 0),
            'vence'     => $filtered->sortBy(fn ($c) => $info[$c->id]['days_left'] ?? PHP_INT_MAX),
            'alta'      => $filtered->sortByDesc(fn ($c) => $c->created_at?->timestamp ?? 0),
            default     => $filtered,
        };

        $page = max(1, (int) $request->input('page', 1));
        $companies = new \Illuminate\Pagination\LengthAwarePaginator(
            $filtered->slice(($page - 1) * 15, 15)->values(), $filtered->count(), 15, $page,
            ['path' => $request->url(), 'query' => $request->query()],
        );

        return view('system.companies.index', [
            'companies' => $companies,
            'info'      => $info,
            'counts'    => $counts,
            'total'     => $all->count(),
            'filters'   => ['q' => $q, 'estado' => $status, 'actividad' => $level, 'orden' => $sort],
        ]);
    }

    public function create()
    {
        return view('system.companies.create', [
            'plans'      => Plan::where('active', true)->orderBy('sort_order')->orderBy('price')->get(),
            'currencies' => \App\Models\CompanySetting::baseCurrencies(),
            'countries'  => \App\Models\CompanySetting::COUNTRIES,
            'timezones'  => \App\Models\CompanySetting::timezoneOptions(),
        ]);
    }

    public function store(StoreCompanyRequest $request)
    {
        $data = $request->validated();
        $planId = $data['plan_id'] ?? null;
        $setup = array_intersect_key($data, array_flip(['branch_name', 'branch_address', 'admin_name', 'admin_email', 'admin_password', 'currency', 'currency_symbol', 'country', 'timezone']));
        $extras = $data['extra_currencies'] ?? [];
        unset($data['plan_id'], $data['branch_name'], $data['branch_address'], $data['admin_name'], $data['admin_email'], $data['admin_password'], $data['currency'], $data['currency_symbol'], $data['country'], $data['timezone'], $data['extra_currencies']);

        if ($request->hasFile('logo')) {
            $data['logo'] = $request->file('logo')->store('logos', 'public');
        }

        [$company, $credentials] = DB::transaction(function () use ($data, $planId, $setup, $extras) {
            $company = Company::create($data);

            // Si se seleccionó un plan, se crea la suscripción iniciando el periodo de prueba.
            if ($planId && ($plan = Plan::find($planId))) {
                Subscription::create([
                    'company_id' => $company->id,
                    'plan_id' => $plan->id,
                    'status' => 'trial',
                    'trial_ends_at' => now()->addDays((int) ($plan->trial_days ?? config('saas.default_trial_days'))),
                    'starts_at' => now(),
                    'ends_at' => null,
                    'amount' => $plan->price,
                    'created_by' => auth()->id(),
                ]);
            }

            // Sucursal, almacén, administrador (usuario + personal) y caja: lista para usarse.
            $credentials = app(CompanyProvisioner::class)->provision($company, $setup);
            if ($extras) {
                $setting = CompanySetting::firstOrNew(['company_id' => $company->id]);
                $setting->extra_currencies = $this->cleanExtras($extras, (string) $setting->currency);
                $setting->save();
                CompanySetting::forget($company->id);
            }

            return [$company, $credentials];
        });

        // Las credenciales se muestran una sola vez en la ficha de la empresa.
        return redirect()->route('companies.show', $company)
            ->with('success', 'Empresa creada y lista para usarse.')
            ->with('credentials', $credentials);
    }

    public function show(Company $company)
    {
        $users = $company->users()->orderBy('users.id')->get();
        $roles = \App\Models\Role::whereIn('id', $users->pluck('pivot.role_id')->filter())->pluck('name', 'id');
        $adminRole = \App\Models\Role::where('slug', 'admin')->value('id');
        // El administrador principal: el primero con rol de administrador (el que se creó con la empresa).
        $admin = $users->first(fn ($u) => (int) $u->pivot->role_id === (int) $adminRole) ?? $users->first();
        $count = fn (string $table) => DB::table($table)->where('company_id', $company->id)
            ->when(\Illuminate\Support\Facades\Schema::hasColumn($table, 'deleted_at'), fn ($q) => $q->whereNull('deleted_at'))->count();

        $activity = app(\App\Services\CompanyActivity::class);
        $subscription = $company->currentSubscription()?->load('plan');
        // El pago que cubre el último periodo: el que se puede corregir desde aquí con «Cambiar periodo».
        $periodPayment = $subscription?->payments()->where('status', 'confirmed')
            ->whereNotNull('period_start')->whereNotNull('period_end')
            ->orderByDesc('period_end')->orderByDesc('id')->first();

        return view('system.companies.show', [
            'periodPayment' => $periodPayment,
            'activity'     => $activity->detail($company),
            'userActivity' => $activity->users($company),
            'company'      => $company,
            'users'        => $users,
            'roles'        => $roles,
            'admin'        => $admin,
            'setting'      => CompanySetting::firstOrNew(['company_id' => $company->id]),
            'subscription' => $subscription,
            'branches'     => \App\Models\Branch::withoutGlobalScopes()->whereNull('deleted_at')->where('company_id', $company->id)
                ->with('warehouse')->withCount(['cajas', 'personals'])->orderBy('id')->get(),
            'stats'        => [
                'clients'  => $count('clients'),
                'services' => $count('services'),
                'products' => $count('products'),
                'personal' => $count('personals'),
                'sales'    => DB::table('sales')->where('company_id', $company->id)->whereNull('deleted_at')->where('status', 'completada')->count(),
                'lastSale' => DB::table('sales')->where('company_id', $company->id)->whereNull('deleted_at')->max('sale_date'),
            ],
        ]);
    }

    /**
     * Nueva contraseña para un usuario del salón: la actual deja de funcionar y la
     * nueva se muestra una vez, lista para copiar (la anterior no se puede ver).
     */
    public function resetPassword(Company $company, \App\Models\User $user)
    {
        abort_unless($company->users()->whereKey($user->id)->exists() && !$user->is_super_admin, 404);

        $password = app(CompanyProvisioner::class)->password();
        $user->forceFill(['password' => \Illuminate\Support\Facades\Hash::make($password)])->save();
        // Cierra sus sesiones en la app: con la contraseña nueva entra de nuevo.
        if (method_exists($user, 'tokens')) {
            $user->tokens()->delete();
        }

        return redirect()->route('companies.show', $company)->with('credentials', [
            'company'   => $company->name,
            'username'  => $user->name,
            'email'     => $user->email,
            'password'  => $password,
            'generated' => true,
            'reset'     => true,
            'user_id'   => $user->id,
        ]);
    }

    public function edit(Company $company)
    {
        return view('system.companies.edit', [
            'company'    => $company,
            'setting'    => CompanySetting::firstOrNew(['company_id' => $company->id]),
            'currencies' => CompanySetting::baseCurrencies(),
            'countries'  => CompanySetting::COUNTRIES,
            'timezones'  => CompanySetting::timezoneOptions(),
            // Para avisar que cambiar la moneda no convierte lo ya vendido.
            'salesCount' => DB::table('sales')->where('company_id', $company->id)->count(),
            // Para recomendar cerrarlas antes de cambiar la zona horaria.
            // Monedas adicionales que no se pueden quitar porque las usan formas de pago o cuentas activas.
            'extraInUse' => $this->currenciesInUse($company->id),
            'openCash'   => DB::table('cash_sessions')->join('cash_registers', 'cash_registers.id', '=', 'cash_sessions.cash_register_id')
                ->where('cash_registers.company_id', $company->id)->where('cash_sessions.status', 'open')->count(),
        ]);
    }

    public function update(StoreCompanyRequest $request, Company $company)
    {
        $data = $request->validated();
        $region = array_intersect_key($data, array_flip(['currency', 'currency_symbol', 'country', 'timezone', 'extra_currencies']));
        $region['extra_currencies'] = $region['extra_currencies'] ?? [];
        $data = array_diff_key($data, $region + ['plan_id' => null]);

        if ($request->hasFile('logo')) {
            // Elimina el logo anterior si existía.
            if ($company->logo) {
                Storage::disk('public')->delete($company->logo);
            }
            $data['logo'] = $request->file('logo')->store('logos', 'public');
        }

        DB::transaction(function () use ($company, $data, $region) {
            $company->update($data);
            $this->saveRegion($company, $region);
        });

        return redirect()->route('companies.show', $company)->with('success', 'Empresa actualizada exitosamente');
    }

    /**
     * País, zona horaria y moneda (en Preferencias). Si cambia la moneda y los
     * billetes del cierre eran los sugeridos, pasan a seguir a la moneda nueva;
     * una lista propia del salón se conserva.
     */
    protected function saveRegion(Company $company, array $region): void
    {
        $setting = CompanySetting::firstOrNew(['company_id' => $company->id]);
        $previous = $setting->currency;
        $currency = $region['currency'];

        // Una moneda adicional en uso (formas de pago o cuentas activas) no se puede quitar.
        $extras = $this->cleanExtras($region['extra_currencies'] ?? [], $currency);
        $removed = array_diff($this->currenciesInUse($company->id), $extras, [$currency]);
        if ($removed) {
            throw ValidationException::withMessages(['extra_currencies' => 'No se puede quitar ' . implode(', ', $removed)
                . ': la usan formas de pago o cuentas del salón. Primero desactívalas o cámbiales la moneda.']);
        }

        $setting->fill([
            'extra_currencies' => $extras ?: null,
            'country'         => ($region['country'] ?? null) ?: null,
            'timezone'        => $region['timezone'],
            'currency'        => $currency,
            'currency_symbol' => trim((string) ($region['currency_symbol'] ?? '')) ?: CompanySetting::currencySymbol($currency),
        ]);

        $saved = $setting->cash_denominations;
        if ($previous !== $currency && is_array($saved) && isset($saved['billete'], $saved['moneda'])) {
            $setting->cash_denominations = CompanySetting::denominationsToStore($saved, $currency, $previous);
        }

        $setting->save();
        CompanySetting::forget($company->id);
    }

    /** Códigos válidos, en mayúsculas, sin repetir y sin la moneda base. */
    protected function cleanExtras(array $codes, string $base): array
    {
        $all = CompanySetting::allCurrencies();
        $codes = array_map(fn ($c) => strtoupper(trim((string) $c)), $codes);

        return array_values(array_unique(array_filter($codes, fn ($c) => isset($all[$c]) && $c !== strtoupper($base))));
    }

    /** Monedas (distintas de la base) que usan formas de pago o cuentas activas de la empresa. */
    protected function currenciesInUse(int $companyId): array
    {
        $methods = PaymentMethod::withoutGlobalScopes()->where('company_id', $companyId)->where('active', true)->whereNotNull('currency')->pluck('currency');
        $accounts = FinancialAccount::withoutGlobalScopes()->where('company_id', $companyId)->where('active', true)->whereNotNull('currency')->pluck('currency');

        return $methods->concat($accounts)->map(fn ($c) => strtoupper($c))->unique()->values()->all();
    }

    public function destroy(Company $company)
    {
        $company->delete();

        return redirect()->route('companies.index')->with('success', 'Empresa eliminada exitosamente');
    }
}
