<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\CashSession;
use App\Models\Personal;

/**
 * Sucursal de una operación (venta, cita, movimiento de inventario), para
 * que con varias sucursales se sepa siempre de cuál es. Orden:
 *   0. la sucursal fija de quien registra,
 *   1. la de la caja donde se cobra (manda: el dinero, la venta, el stock y
 *      las comisiones quedan siempre en la misma sucursal),
 *   2. la indicada (si es de la empresa),
 *   3. la del profesional o de quien registra,
 *   4. la única sucursal de la empresa.
 * Con varias sucursales y sin ninguna pista devuelve null.
 */
class BranchResolver
{
    public function resolve(int $companyId, ?int $branchId = null, ?int $cashSessionId = null, ?int $personalId = null, ?int $userId = null): ?int
    {
        // Quien tiene la sucursal fija registra siempre en la suya.
        if ($locked = \App\Support\BranchFilter::locked($companyId)) {
            return $locked;
        }

        if ($cashSessionId && ($fromCash = $this->cashBranch($companyId, $cashSessionId))) {
            return $fromCash;
        }

        if ($branchId && $this->belongs($companyId, $branchId)) {
            return $branchId;
        }

        $personal = $personalId
            ? Personal::withoutGlobalScopes()->where('company_id', $companyId)->find($personalId)
            : ($userId ? Personal::withoutGlobalScopes()->where('company_id', $companyId)->where('user_id', $userId)->first() : null);
        if ($personal?->branch_id) {
            return (int) $personal->branch_id;
        }

        return $this->onlyBranch($companyId);
    }

    /** Sucursal de la caja de un turno (null si la caja no tiene sucursal o no es de la empresa). */
    public function cashBranch(int $companyId, int $cashSessionId): ?int
    {
        $register = CashSession::withoutGlobalScopes()->whereKey($cashSessionId)->with(['register' => fn ($q) => $q->withoutGlobalScopes()->select('id', 'company_id', 'branch_id')])->first()?->register;

        return $register && (int) $register->company_id === $companyId && $register->branch_id ? (int) $register->branch_id : null;
    }

    /**
     * ¿Puede este usuario cobrar en esa caja? Con la sucursal fija, solo en las
     * cajas de su sucursal.
     */
    public function canUseCash(int $companyId, int $cashSessionId): bool
    {
        $locked = \App\Support\BranchFilter::locked($companyId);

        return !$locked || $this->cashBranch($companyId, $cashSessionId) === $locked;
    }

    /**
     * Turnos abiertos donde puede cobrar el usuario, cada uno con su sucursal.
     * Primero el que abrió él mismo, después los de su sucursal, después el resto.
     *
     * @return array<int, array{id:int, name:string, branch_id:?int, branch:?string, mine:bool}>
     */
    public function openSessionsFor(int $companyId, ?int $userId): array
    {
        $locked = \App\Support\BranchFilter::locked($companyId);
        $home = $userId ? $this->defaultFor($companyId, $userId) : null;

        return CashSession::withoutGlobalScopes()->where('status', 'open')
            ->with(['register' => fn ($q) => $q->withoutGlobalScopes()->with(['branch' => fn ($b) => $b->withoutGlobalScopes()->select('id', 'name')])])
            ->whereHas('register', fn ($q) => $q->withoutGlobalScopes()->where('company_id', $companyId)
                ->when($locked, fn ($q) => $q->where('branch_id', $locked)))
            ->get()
            ->map(fn ($s) => [
                'id'        => $s->id,
                'name'      => $s->register?->name ?? 'Caja',
                'branch_id' => $s->register?->branch_id ? (int) $s->register->branch_id : null,
                'branch'    => $s->register?->branch?->name,
                'mine'      => $userId && (int) $s->opened_by === $userId,
            ])
            ->sortBy(fn ($s) => [$s['mine'] ? 0 : 1, $home && $s['branch_id'] === $home ? 0 : 1, $s['branch'] ?? '', $s['name']])
            ->values()->all();
    }

    /** Sucursal con la que arranca un usuario en el POS o la agenda. */
    public function defaultFor(int $companyId, int $userId): ?int
    {
        return $this->resolve($companyId, userId: $userId);
    }

    /** Almacén principal de la sucursal (de donde salen sus productos). */
    public function warehouseOf(?int $branchId): ?int
    {
        return $branchId ? Branch::withoutGlobalScopes()->whereKey($branchId)->value('warehouse_id') : null;
    }

    protected function onlyBranch(int $companyId): ?int
    {
        $ids = Branch::withoutGlobalScopes()->whereNull('deleted_at')->where('company_id', $companyId)->where('active', true)->limit(2)->pluck('id');

        return $ids->count() === 1 ? (int) $ids->first() : null;
    }

    protected function belongs(int $companyId, int $branchId): bool
    {
        return Branch::withoutGlobalScopes()->whereNull('deleted_at')->where('company_id', $companyId)->whereKey($branchId)->exists();
    }
}
