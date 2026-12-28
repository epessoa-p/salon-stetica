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
            'currencies' => CompanySetting::baseCurrencies(),
            'countries'  => CompanySetting::COUNTRIES,
            'timezones'  => CompanySetting::timezoneOptions(),
            // País, moneda y zona horaria: el salón los ve, solo el super admin los cambia.
            'regionLocked' => !$user->is_super_admin,
            // Reglas de redondeo: la pantalla avisa qué precios no cumplirían la regla elegida.
            'catalogPrices' => $company ? $this->catalogPrices($company->id) : [],
        ]);
    }

    /** Precios de venta del catálogo: [tipo, nombre, precio], para revisar la regla de redondeo. */
    protected function catalogPrices(int $companyId): array
    {
        $sources = [
            'Servicio'  => \App\Models\Service::class,
            'Producto'  => \App\Models\Product::class,
            'Combo'     => \App\Models\Combo::class,
            'Paquete'   => \App\Models\ServicePackage::class,
            'Membresía' => \App\Models\MembershipPlan::class,
        ];
        $rows = [];

        foreach ($sources as $kind => $model) {
            $model::withoutGlobalScopes()->where('company_id', $companyId)->where('active', true)->whereNull('deleted_at')
                ->orderBy('name')->get(['name', 'price'])
                ->each(function ($r) use (&$rows, $kind) {
                    $rows[] = [$kind, $r->name, round((float) $r->price, 2)];
                });
        }

        return $rows;
    }

    public function update(Request $request)
    {
        $company = $this->targetCompany($request);

        if (!$company) {
            return back()->withInput()->withErrors(['error' => 'Selecciona una empresa para guardar sus preferencias.']);
        }

        // Cambiar la moneda o la zona horaria con datos cargados perjudica al salón
        // (lo vendido se lee en otra moneda; "hoy" y la caja se corren): solo el super admin.
        $regionLocked = !auth()->user()->is_super_admin;
        $current = CompanySetting::firstOrNew(['company_id' => $company->id]);

        $validated = $request->validate(($regionLocked ? [] : [
            'currency'                 => ['required', 'string', 'max:10'],
            'currency_symbol'          => ['required', 'string', 'max:10'],
            'country'                  => ['nullable', 'in:' . implode(',', array_keys(CompanySetting::COUNTRIES))],
            'timezone'                 => ['required', 'in:' . implode(',', array_keys(CompanySetting::timezoneOptions()))],
        ]) + [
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
            // Gift cards: si el formulario no los trae (otros orígenes), se mantienen.
            'gift_card_months'         => ['sometimes', 'required', 'integer', 'min:0', 'max:120'],
            'gift_card_amounts'        => ['sometimes', 'nullable', 'string', 'max:100', 'regex:/^[0-9.,\s]*$/'],
            'appointment_slot_minutes' => ['required', 'integer', 'min:5', 'max:240'],
            'attendance_tolerance_minutes' => ['required', 'integer', 'min:0', 'max:120'],
            'amount_step'              => ['required', 'in:' . implode(',', array_keys(CompanySetting::AMOUNT_STEPS))],
        ]);

        $validated['tax_included'] = $request->boolean('tax_included');
        // Pago dividido: solo si el formulario lo trae (otros orígenes no lo apagan).
        if ($request->has('split_payments')) {
            $validated['split_payments'] = $request->boolean('split_payments');
        }
        // Multimoneda: solo se muestra (y se guarda) si el salón cobra en otras monedas.
        if ($request->has('commission_in_payment_currency')) {
            $validated['commission_in_payment_currency'] = $request->boolean('commission_in_payment_currency');
        }
        $validated += $request->validate([
            'cash_close_mode' => ['required', 'in:' . implode(',', array_keys(CompanySetting::CLOSE_MODES))],
            'bills'           => ['nullable', 'string', 'max:300'],
            'coins'           => ['nullable', 'string', 'max:300'],
        ]);
        $validated['cash_denominations'] = CompanySetting::denominationsToStore(
            CompanySetting::parseDenominations($validated['bills'] ?? '', $validated['coins'] ?? ''),
            $validated['currency'] ?? $current->currency,
            $current->currency,
        );
        unset($validated['bills'], $validated['coins']);

        // Grupos de avisos de la campanita: se guardan solo los apagados (null = todos encendidos).
        if ($request->has('notif')) {
            $off = collect(array_keys(CompanySetting::NOTIFICATION_GROUPS))
                ->filter(fn ($g) => !$request->boolean("notif.$g"))
                ->mapWithKeys(fn ($g) => [$g => false])->all();
            $validated['notification_groups'] = $off ?: null;
        }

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
