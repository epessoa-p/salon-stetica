<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCompanyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return auth()->user()->is_super_admin;
    }

    /** Códigos de moneda en mayúsculas antes de validar («usdt» → «USDT»). */
    protected function prepareForValidation(): void
    {
        if (is_array($this->input('extra_currencies'))) {
            $this->merge(['extra_currencies' => array_map(fn ($c) => strtoupper(trim((string) $c)), $this->input('extra_currencies'))]);
        }
    }

    public function rules(): array
    {
        // En edición se ignora la propia empresa para no marcar el RUC como repetido.
        $companyId = $this->route('company')?->id;

        // Al crear se arma también la sucursal principal y el acceso del administrador.
        $onCreate = $companyId ? [] : [
            'branch_name'    => ['nullable', 'string', 'max:120'],
            'branch_address' => ['nullable', 'string', 'max:255'],
            'admin_name'     => ['required', 'string', 'max:120'],
            'admin_email'    => ['required', 'email', 'max:255', Rule::unique('users', 'email')],
            'admin_password' => ['nullable', 'string', 'min:8', 'max:100'],
        ];

        // País, zona horaria y moneda: al crear y al editar (solo el super admin los cambia).
        $region = [
            'currency'        => ['required', Rule::in(array_keys(\App\Models\CompanySetting::baseCurrencies()))],
            'currency_symbol' => ['nullable', 'string', 'max:10'],
            'country'         => ['nullable', Rule::in(array_keys(\App\Models\CompanySetting::COUNTRIES))],
            'timezone'        => ['required', Rule::in(array_keys(\App\Models\CompanySetting::timezoneOptions()))],
            // Monedas en que también cobra (multimoneda).
            'extra_currencies'   => ['nullable', 'array'],
            'extra_currencies.*' => [Rule::in(array_keys(\App\Models\CompanySetting::allCurrencies()))],
        ];

        return $onCreate + $region + [
            'name' => 'required|string|max:255',
            'ruc' => [
                'nullable', 'string', 'max:20',
                Rule::unique('companies', 'ruc')->ignore($companyId),
            ],
            'address' => 'nullable|string|max:255',
            'phone' => 'nullable|string|max:20',
            'email' => 'nullable|email|max:255',
            'description' => 'nullable|string',
            'primary_color' => ['nullable', 'regex:/^#([0-9A-Fa-f]{6})$/'],
            'secondary_color' => ['nullable', 'regex:/^#([0-9A-Fa-f]{6})$/'],
            'logo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp,svg', 'max:2048'],
            'plan_id' => ['nullable', 'exists:plans,id'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'El nombre de la empresa es requerido',
            'ruc.unique' => 'Este RUC ya está registrado',
            'admin_name.required' => 'Escribe el nombre del administrador de la empresa.',
            'admin_email.required' => 'Escribe el correo del administrador: con él inicia sesión.',
            'admin_email.unique' => 'Ese correo ya tiene un usuario en el sistema.',
            'admin_password.min' => 'La contraseña debe tener al menos 8 caracteres (o déjala vacía para generarla).',
            'currency.required' => 'Elige la moneda de la empresa.',
            'currency.in' => 'Elige una moneda de la lista.',
            'country.in' => 'Elige un país de la lista.',
            'timezone.required' => 'Elige la zona horaria del salón.',
            'timezone.in' => 'Elige una zona horaria de la lista.',
        ];
    }
}
