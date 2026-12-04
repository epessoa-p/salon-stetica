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

    public function index()
    {
        $companies = Company::paginate(15);
        return view('system.companies.index', compact('companies'));
    }

    public function create()
    {
        return view('system.companies.create', [
            'plans'      => Plan::where('active', true)->orderBy('sort_order')->orderBy('price')->get(),
            'currencies' => \App\Models\CompanySetting::CURRENCIES,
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
        $users = $company->users()->paginate(10);
        return view('system.companies.show', compact('company', 'users'));
    }

    public function edit(Company $company)
    {
        return view('system.companies.edit', [
            'company'    => $company,
            'setting'    => CompanySetting::firstOrNew(['company_id' => $company->id]),
            'currencies' => CompanySetting::CURRENCIES,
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
            'currency_symbol' => trim((string) ($region['currency_symbol'] ?? '')) ?: (CompanySetting::CURRENCIES[$currency][1] ?? $currency),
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
