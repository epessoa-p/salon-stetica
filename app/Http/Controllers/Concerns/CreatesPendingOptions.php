<?php

namespace App\Http\Controllers\Concerns;

use Illuminate\Support\Facades\DB;

/**
 * Selects con «crear al guardar» (data-create-later en glamora-select.js).
 *
 * Lo escrito que no existe llega como «new:NOMBRE». La regla lo acepta si el
 * usuario puede crear ese dato; al guardar, createPendingOptions() lo crea (o usa
 * el que ya tenga ese nombre en la empresa) dentro de la transacción del registro.
 */
trait CreatesPendingOptions
{
    /** Id existente en $table, o «new:NOMBRE» (2 a 255 caracteres) si tiene el permiso $createPermission. */
    protected function pendingOptionRule(string $table, string $label, string $createPermission): \Closure
    {
        return function (string $attribute, $value, \Closure $fail) use ($table, $label, $createPermission) {
            $value = (string) $value;
            if (str_starts_with($value, 'new:')) {
                $user = auth()->user();
                if (!$user || !$user->hasPermissionInCompany($createPermission, $user->getCurrentCompany())) {
                    $fail("No tienes permiso para crear {$this->lower($label)}s nuevas.");
                    return;
                }
                $len = mb_strlen(trim(mb_substr($value, 4)));
                if ($len < 2 || $len > 255) $fail("$label nueva debe tener entre 2 y 255 caracteres.");
                return;
            }
            if (!ctype_digit($value) || DB::table($table)->where('id', $value)->doesntExist()) {
                $fail("$label elegida no es válida.");
            }
        };
    }

    /** ¿El valor es una opción por crear («new:NOMBRE»)? */
    protected function isPendingOption($value): bool
    {
        return str_starts_with((string) $value, 'new:');
    }

    /**
     * Cambia cada «new:NOMBRE» de $fields (campo => clase del modelo) por el id
     * de la fila creada o de la que ya existía con ese nombre (reactivándola).
     */
    protected function createPendingOptions(array $data, array $fields, int $companyId): array
    {
        foreach ($fields as $field => $model) {
            $value = (string) ($data[$field] ?? '');
            if (!$this->isPendingOption($value)) continue;
            $name = mb_strtoupper(preg_replace('/\s+/u', ' ', trim(mb_substr($value, 4))));
            $row = $model::where('company_id', $companyId)->where('name', $name)->first()
                ?? $model::create(['company_id' => $companyId, 'name' => $name, 'active' => true, 'created_by' => auth()->id()]);
            if (!$row->active) $row->update(['active' => true]);
            $data[$field] = $row->id;
        }

        return $data;
    }

    private function lower(string $label): string
    {
        return mb_strtolower(preg_replace('/^(La|El) /u', '', $label));
    }
}
