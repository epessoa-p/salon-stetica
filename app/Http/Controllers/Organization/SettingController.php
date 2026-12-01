<?php

namespace App\Http\Controllers\Organization;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\CompanySetting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class SettingController extends Controller
{
    public function edit(Request $request)
    {
        $user = auth()->user();
        $companies = $user->is_super_admin ? Company::orderBy('name')->get() : collect();
        $company = $this->targetCompany($request);

        return view('organization.settings.edit', [
            'company'    => $company,
            'companies'  => $companies,
            'setting'    => $company ? CompanySetting::firstOrNew(['company_id' => $company->id]) : new CompanySetting(),
            'currencies' => CompanySetting::CURRENCIES,
            'countries'  => CompanySetting::COUNTRIES,
            'timezones'  => CompanySetting::timezoneOptions(),
        ]);
    }

    public function update(Request $request)
    {
        $company = $this->targetCompany($request);

        if (!$company) {
            return back()->withInput()->withErrors(['error' => 'Selecciona una empresa para guardar sus preferencias.']);
        }

        $validated = $request->validate([
            'currency'                 => ['required', 'string', 'max:10'],
            'currency_symbol'          => ['required', 'string', 'max:10'],
            'country'                  => ['nullable', 'in:' . implode(',', array_keys(CompanySetting::COUNTRIES))],
            'timezone'                 => ['required', 'in:' . implode(',', array_keys(CompanySetting::timezoneOptions()))],
            'tax_rate'                 => ['required', 'numeric', 'min:0', 'max:100'],
            'tax_label'                => ['required', 'string', 'max:30'],
            'invoice_business_name'    => ['nullable', 'string', 'max:255'],
            'invoice_nit'              => ['nullable', 'string', 'max:30'],
            'invoice_address'          => ['nullable', 'string', 'max:255'],
            'invoice_phone'            => ['nullable', 'string', 'max:40'],
            'invoice_footer'           => ['nullable', 'string', 'max:500'],
            'sale_prefix'              => ['required', 'string', 'max:10'],
            'sale_padding'             => ['required', 'integer', 'min:1', 'max:12'],
            'quote_valid_days'         => ['required', 'integer', 'min:1', 'max:365'],
            'receivable_default_days'  => ['required', 'integer', 'min:1', 'max:365'],
            'appointment_slot_minutes' => ['required', 'integer', 'min:5', 'max:240'],
            'attendance_tolerance_minutes' => ['required', 'integer', 'min:0', 'max:120'],
        ]);

        $validated['tax_included'] = $request->boolean('tax_included');
        $validated += $request->validate([
            'cash_close_mode' => ['required', 'in:' . implode(',', array_keys(CompanySetting::CLOSE_MODES))],
            'bills'           => ['nullable', 'string', 'max:300'],
            'coins'           => ['nullable', 'string', 'max:300'],
        ]);
        $validated['cash_denominations'] = CompanySetting::denominationsToStore(
            CompanySetting::parseDenominations($validated['bills'] ?? '', $validated['coins'] ?? ''),
            $validated['currency'],
            CompanySetting::where('company_id', $company->id)->value('currency'),
        );
        unset($validated['bills'], $validated['coins']);

        try {
            CompanySetting::updateOrCreate(['company_id' => $company->id], $validated);
            CompanySetting::forget($company->id);

            return redirect()
                ->route('settings.edit', $request->only('company_id'))
                ->with('success', 'Preferencias guardadas.');
        } catch (\Throwable $e) {
            Log::error('Error al guardar preferencias', ['company_id' => $company->id, 'message' => $e->getMessage()]);

            return back()->withInput()->withErrors(['error' => 'No fue posible guardar las preferencias.']);
        }
    }

    /** El super admin elige empresa por querystring; los demás usan la suya. */
    protected function targetCompany(Request $request): ?Company
    {
        $user = auth()->user();

        if (!$user->is_super_admin) {
            return $user->getCurrentCompany();
        }

        $id = (int) $request->input('company_id');

        return $id ? Company::find($id) : null;
    }
}
