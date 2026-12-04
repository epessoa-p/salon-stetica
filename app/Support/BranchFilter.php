<?php

namespace App\Support;

use App\Models\Branch;
use App\Models\Company;
use App\Models\Personal;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Filtro «Sucursal» (Panel, Agenda, Ventas, Gastos, Caja, Personal, Comisiones,
 * Reportes). Solo aparece si el salón tiene más de una; sin elegir, es de todo
 * el salón.
 *
 * Sucursal fija: quien NO tiene el permiso «Ver todas las sucursales»
 * (branches.all) y tiene una sucursal asignada en su ficha de personal solo ve
 * la suya; no puede elegir otra ni «Todas».
 */
class BranchFilter
{
    /** Reportes que se pueden ver por sucursal (las demás pestañas son de todo el salón). */
    public const REPORTS = ['ventas', 'servicios', 'clientes', 'personal', 'caja', 'analisis', 'ganancias'];

    /** Permiso para ver todas las sucursales. */
    public const ALL_PERMISSION = 'branches.all';

    /**
     * Sucursales del salón para el filtro: [['id', 'name', 'active', 'locked']].
     * Vacío si tiene una sola. Con la sucursal fija, solo la suya (locked = true).
     */
    public static function options(int $companyId): array
    {
        $branches = Branch::withoutGlobalScopes()->where('company_id', $companyId)->whereNull('deleted_at')
            ->orderByDesc('active')->orderBy('name')->get(['id', 'name', 'active']);
        if ($branches->count() < 2) {
            return [];
        }

        $locked = static::locked($companyId);
        if ($locked) {
            $branches = $branches->where('id', $locked);
        }

        return $branches->map(fn ($b) => ['id' => (int) $b->id, 'name' => $b->name, 'active' => (bool) $b->active, 'locked' => (bool) $locked])->values()->all();
    }

    /**
     * Sucursal fija del usuario en sesión (null = puede ver todas). Se calcula
     * una vez por pedido.
     */
    public static function locked(int $companyId): ?int
    {
        $user = auth()->user();
        if (!$user || $user->is_super_admin) {
            return null;
        }

        $key = "branch_lock.{$user->id}.$companyId";
        $attributes = request()->attributes;
        if ($attributes->has($key)) {
            return $attributes->get($key);
        }

        $branchId = null;
        $company = Company::find($companyId);
        if ($company && !$user->hasPermissionInCompany(static::ALL_PERMISSION, $company)) {
            $assigned = Personal::withoutGlobalScopes()->where('company_id', $companyId)->where('user_id', $user->id)->value('branch_id');
            $exists = $assigned && Branch::withoutGlobalScopes()->where('company_id', $companyId)->whereNull('deleted_at')->whereKey($assigned)->exists();
            $branchId = $exists ? (int) $assigned : null;
        }
        $attributes->set($key, $branchId);

        return $branchId;
    }

    /** Almacén de la sucursal fija (null = sin sucursal fija). */
    public static function lockedWarehouse(int $companyId): ?int
    {
        $locked = static::locked($companyId);

        return $locked ? Branch::withoutGlobalScopes()->whereKey($locked)->value('warehouse_id') : null;
    }

    /** La sucursal pedida si es del salón (y tiene más de una); si no, null = todas. Con la sucursal fija, siempre la suya. */
    public static function resolve(int $companyId, mixed $value): ?int
    {
        if ($locked = static::locked($companyId)) {
            return collect(static::options($companyId))->isNotEmpty() ? $locked : null;
        }

        $id = (int) $value;
        if ($id <= 0) {
            return null;
        }

        return collect(static::options($companyId))->firstWhere('id', $id) ? $id : null;
    }

    /**
     * Sucursal elegida en la web. Se recuerda en la sesión (por salón) para que
     * al pasar del Panel a la Agenda o a Reportes siga la misma; `?branch=0`
     * vuelve a «Todas».
     */
    public static function current(Request $request, int $companyId, string $param = 'branch'): ?int
    {
        $key = "branch_filter.$companyId";
        $session = $request->hasSession() ? $request->session() : null;

        if ($request->has($param)) {
            $id = static::resolve($companyId, $request->input($param));
            $id ? $session?->put($key, $id) : $session?->forget($key);

            return $id;
        }

        return $session ? static::resolve($companyId, $session->get($key)) : null;
    }

    /** Personal de una sucursal: el asignado a ella y el que no tiene sucursal (trabaja en todas). */
    public static function staff($query, ?int $branchId, string $column = 'branch_id')
    {
        return $branchId ? $query->where(fn ($q) => $q->where($column, $branchId)->orWhereNull($column)) : $query;
    }

    /**
     * Movimientos de caja de una sucursal: los que la tienen anotada o, si no,
     * los de una caja (sesión) de esa sucursal.
     *
     * @param  \Illuminate\Database\Query\Builder|\Illuminate\Database\Eloquent\Builder  $query
     */
    public static function cashMovements($query, ?int $branchId, string $table = 'cash_movements')
    {
        if (!$branchId) {
            return $query;
        }

        return $query->where(fn ($q) => $q->where("$table.branch_id", $branchId)
            ->orWhere(fn ($w) => $w->whereNull("$table.branch_id")->whereIn("$table.cash_session_id", static::sessionIds($branchId))));
    }

    /** Subconsulta: sesiones de las cajas de una sucursal. */
    public static function sessionIds(int $branchId)
    {
        return DB::table('cash_sessions as cs')->join('cash_registers as cr', 'cr.id', '=', 'cs.cash_register_id')
            ->where('cr.branch_id', $branchId)->select('cs.id');
    }
}
