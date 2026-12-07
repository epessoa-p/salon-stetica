<?php

namespace App\Rules;

use App\Models\CompanySetting;
use App\Support\Tenancy;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Regla de redondeo de la empresa (Preferencias › Reglas de redondeo): el monto
 * debe ir de `amount_step` en `amount_step` (ej. con 0.50 se acepta 2.50, no 2.70).
 *
 * La empresa es la indicada; si no, la del formulario (super admin) o la actual.
 */
class AmountStep implements ValidationRule
{
    public function __construct(protected ?int $companyId = null)
    {
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === null || $value === '' || !is_numeric($value)) {
            return;
        }

        $companyId = $this->companyId ?: ((int) request()->input('company_id') ?: app(Tenancy::class)->id());
        $setting = CompanySetting::current($companyId);

        if (!$setting->fitsStep($value)) {
            $fail('El monto no respeta la regla de redondeo de la empresa: ' . $setting->stepHint() . '.');
        }
    }
}
