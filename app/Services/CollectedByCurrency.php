<?php

namespace App\Services;

use App\Models\CompanySetting;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * «Cobrado por moneda»: lo que entró en dinero en cada moneda (ventas y abonos
 * de cuentas por cobrar), con su equivalente en la moneda base.
 *
 *  - Ventas: sus pagos (sale_payments); una venta anterior a los pagos por moneda
 *    cuenta como un pago en la base por lo que entró en dinero.
 *  - Abonos: receivable_payments del período.
 *  - Las ventas anuladas no cuentan. La propina sí (entró a la caja).
 */
class CollectedByCurrency
{
    /** @return array<int, array{currency: ?string, symbol: string, amount: float, base: float, count: int}> */
    public function rows(int $companyId, Carbon $from, Carbon $to, ?int $branchId = null): array
    {
        $setting = CompanySetting::current($companyId);
        $range = [$from->copy()->startOfDay(), $to->copy()->endOfDay()];
        $sales = fn () => DB::table('sales as s')->where('s.company_id', $companyId)->whereNull('s.deleted_at')
            ->where('s.status', 'completada')->whereBetween('s.sale_date', $range)
            ->when($branchId, fn ($q) => $q->where('s.branch_id', $branchId));

        $acc = [];
        $add = function (?string $currency, float $amount, float $base, int $count) use (&$acc) {
            $k = (string) $currency;
            $acc[$k] ??= ['amount' => 0.0, 'base' => 0.0, 'count' => 0];
            $acc[$k]['amount'] += $amount;
            $acc[$k]['base'] += $base;
            $acc[$k]['count'] += $count;
        };

        // Pagos de ventas, por moneda.
        $paid = $sales()->join('sale_payments as p', 'p.sale_id', '=', 's.id')->where('p.kind', 'pago')
            ->groupBy('p.fx_currency')
            ->selectRaw('p.fx_currency, SUM(p.amount) as base, SUM(COALESCE(p.fx_amount, p.amount)) as amount, COUNT(DISTINCT s.id) as n')->get();
        foreach ($paid as $r) {
            $add($r->fx_currency, (float) $r->amount, (float) $r->base, (int) $r->n);
        }

        // Ventas anteriores (sin pagos guardados): lo que entró en dinero, en la base.
        $legacy = $sales()->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('sale_payments')->whereColumn('sale_payments.sale_id', 's.id'))
            ->leftJoin('receivables as r', 'r.sale_id', '=', 's.id')
            ->selectRaw('SUM(s.total + s.tip - s.credit_applied - s.gift_card_applied - COALESCE(r.amount, 0)) as base, COUNT(*) as n')->first();
        if ($legacy && (float) $legacy->base > 0) {
            $add(null, (float) $legacy->base, (float) $legacy->base, (int) $legacy->n);
        }

        // Abonos de cuentas por cobrar.
        $collections = DB::table('receivable_payments as rp')->where('rp.company_id', $companyId)->whereNull('rp.deleted_at')
            ->whereBetween('rp.paid_at', $range)
            ->when($branchId, fn ($q) => $q->join('receivables as r', 'r.id', '=', 'rp.receivable_id')
                ->join('sales as s', 's.id', '=', 'r.sale_id')->where('s.branch_id', $branchId))
            ->groupBy('rp.fx_currency')
            ->selectRaw('rp.fx_currency, SUM(rp.amount) as base, SUM(COALESCE(rp.fx_amount, rp.amount)) as amount, COUNT(DISTINCT rp.receipt_number) as n')->get();
        foreach ($collections as $r) {
            $add($r->fx_currency, (float) $r->amount, (float) $r->base, (int) $r->n);
        }

        ksort($acc); // la base ('') primero

        return collect($acc)->map(fn ($r, $c) => [
            'currency' => $c === '' ? null : $c,
            'symbol'   => $c === '' ? $setting->currency_symbol : $setting->symbolFor($c),
            'amount'   => round($r['amount'], 2),
            'base'     => round($r['base'], 2),
            'count'    => $r['count'],
        ])->filter(fn ($r) => abs($r['amount']) >= 0.005)->values()->all();
    }

    /** «Bs 1.200,00 · $ 40,00» */
    public static function label(array $rows): string
    {
        return collect($rows)->map(fn ($r) => $r['symbol'] . ' ' . number_format($r['amount'], 2))->implode(' · ');
    }

    /** ¿Hay algo en otra moneda? Entonces vale la pena mostrar el detalle. */
    public static function isMixed(array $rows): bool
    {
        return collect($rows)->contains(fn ($r) => $r['currency'] !== null);
    }
}
