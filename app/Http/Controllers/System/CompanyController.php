<?php

namespace App\Http\Controllers\System;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreCompanyRequest;
use App\Models\Company;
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
        unset($data['plan_id'], $data['branch_name'], $data['branch_address'], $data['admin_name'], $data['admin_email'], $data['admin_password'], $data['currency'], $data['currency_symbol'], $data['country'], $data['timezone']);

        if ($request->hasFile('logo')) {
            $data['logo'] = $request->file('logo')->store('logos', 'public');
        }

        [$company, $credentials] = DB::transaction(function () use ($data, $planId, $setup) {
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
            return [$company, app(CompanyProvisioner::class)->provision($company, $setup)];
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
        return view('system.companies.edit', compact('company'));
    }

    public function update(StoreCompanyRequest $request, Company $company)
    {
        $data = $request->validated();

        if ($request->hasFile('logo')) {
            // Elimina el logo anterior si existía.
            if ($company->logo) {
                Storage::disk('public')->delete($company->logo);
            }
            $data['logo'] = $request->file('logo')->store('logos', 'public');
        }

        $company->update($data);

        return redirect()->route('companies.show', $company)->with('success', 'Empresa actualizada exitosamente');
    }

    public function destroy(Company $company)
    {
        $company->delete();

        return redirect()->route('companies.index')->with('success', 'Empresa eliminada exitosamente');
    }
}
