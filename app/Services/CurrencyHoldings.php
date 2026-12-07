<?php

namespace App\Services;

use App\Models\Caja;
use App\Models\CashMovement;
use App\Models\CashSession;
use App\Models\CompanySetting;
use App\Models\ExchangeRate;
use App\Models\FinancialAccount;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * «Por moneda»: cuánto dinero hay hoy en cada moneda y dónde está, y lo que
 * entró y salió en cada una en el período. Lo usan Finanzas (web) y la API.
 *
 *  - Cuentas: el saldo de cada cuenta de Tesorería, en su moneda.
 *  - Cajas: el cajón de cada moneda. Una caja abierta, lo esperado; una cerrada,
 *    lo que se contó al cerrarla (lo que quedó, si no se traspasó a una cuenta).
 *  - Lo cobrado con una forma que tiene cuenta destino ya está en esa cuenta.
 *  - El equivalente usa el tipo de cambio de hoy (o el último cargado).
 *  - Entró / salió: sin traspasos (mueven el dinero de lugar) ni anulados.
 */
class CurrencyHoldings
{
    public function __construct(protected int $companyId) {}

    public function build(Carbon $from, Carbon $to): array
    {
        $setting = CompanySetting::current($this->companyId);
        $baseCode = strtoupper((string) ($setting->currency ?: 'BOB'));
        $code = fn (?string $c) => $setting->isBaseCurrency($c) ? $baseCode : strtoupper($c);

        $rows = [];
        $row = function (string $c) use (&$rows, $setting, $baseCode) {
            return $rows[$c] ??= [
                'currency' => $c,
                'name'     => CompanySetting::currencyName($c),
                'symbol'   => $setting->symbolFor($c === $baseCode ? null : $c),
                'is_base'  => $c === $baseCode,
                'places'   => [],
                'in'       => 0.0,
                'out'      => 0.0,
            ];
        };
        foreach (array_keys($setting->acceptedCurrencies()) as $c) {
            $row($c);
        }

        // Cuentas de Tesorería, en su moneda.
        $accounts = FinancialAccount::withoutGlobalScopes()->where('company_id', $this->companyId)
            ->whereNull('deleted_at')->withBalance()->orderBy('name')->get();
        foreach ($accounts as $a) {
            $amount = $a->shownBalance();
            if (!$a->active && abs($amount) < 0.005) {
                continue;
            }
            $c = $code($a->currency);
            $row($c);
            $rows[$c]['places'][] = ['kind' => 'cuenta', 'name' => $a->name, 'detail' => $a->typeLabel() . ($a->active ? '' : ' · inactiva'), 'amount' => $amount];
        }

        // Cajas: el cajón de cada moneda en su último turno.
        $registers = Caja::withoutGlobalScopes()->where('company_id', $this->companyId)->whereNull('deleted_at')
            ->with(['branch' => fn ($q) => $q->withoutGlobalScopes()])->orderBy('name')->get();
        $multiBranch = $registers->pluck('branch_id')->filter()->unique()->count() > 1;
        foreach ($registers as $r) {
            $s = CashSession::where('cash_register_id', $r->id)->orderByDesc('opened_at')->orderByDesc('id')->first();
            if (!$s) {
                continue;
            }
            $open = $s->isOpen();
            $detail = $open ? 'Caja abierta · esperado' : 'Quedó al cerrar el ' . $s->closed_at?->format('d/m/Y H:i');
            $name = $r->name . ($multiBranch && $r->branch ? ' · ' . $r->branch->name : '');

            $base = $open ? $s->expectedBalance() : (float) ($s->closing_amount ?? $s->expected_amount ?? 0);
            if (abs($base) >= 0.005) {
                $rows[$baseCode]['places'][] = ['kind' => 'caja', 'name' => $name, 'detail' => $detail, 'amount' => round($base, 2), 'open' => $open];
            }
            if (!$s->isLegacyClose()) {
                foreach ($s->foreignCash() as $c => $fc) {
                    $amount = (float) ($open ? $fc['expected'] : ($fc['counted'] ?? $fc['expected'] ?? 0));
                    if (abs($amount) < 0.005) {
                        continue;
                    }
                    $row($c);
                    $rows[$c]['places'][] = ['kind' => 'caja', 'name' => $name, 'detail' => $detail, 'amount' => round($amount, 2), 'open' => $open];
                }
            }
        }

        // Entró y salió en el período, en cada moneda.
        $range = [$from->toDateString(), $to->toDateString()];
        $cash = DB::table('cash_movements')->where('company_id', $this->companyId)->whereNull('deleted_at')->whereNull('cancelled_at')
            ->where(fn ($q) => $q->whereNull('category')->orWhere('category', '!=', CashMovement::CATEGORY_TRANSFER))
            ->whereRaw('COALESCE(movement_date, DATE(created_at)) BETWEEN ? AND ?', $range)
            ->groupBy('fx_currency', 'type')
            ->selectRaw('fx_currency, type, SUM(COALESCE(fx_amount, amount)) as total')->get();
        foreach ($cash as $m) {
            $c = $code($m->fx_currency);
            $row($c);
            $rows[$c][$m->type === 'ingreso' ? 'in' : 'out'] += (float) $m->total;
        }
        // Lo que mueve la cuenta por su cuenta (aportes, retiros…): lo demás ya está arriba.
        $acc = DB::table('account_movements as am')->join('financial_accounts as fa', 'fa.id', '=', 'am.financial_account_id')
            ->where('am.company_id', $this->companyId)->whereNull('am.voided_at')->whereNull('am.cash_movement_id')
            ->whereNotIn('am.type', ['traspaso_entrada', 'traspaso_salida'])
            ->whereBetween('am.movement_date', $range)
            ->groupBy('fa.currency', 'am.direction')
            ->selectRaw('fa.currency, am.direction, SUM(CASE WHEN fa.currency IS NULL THEN am.amount ELSE COALESCE(am.fx_amount, 0) END) as total')->get();
        foreach ($acc as $m) {
            $c = $code($m->currency);
            $row($c);
            $rows[$c][$m->direction === 'in' ? 'in' : 'out'] += (float) $m->total;
        }

        // Totales y equivalente con el cambio de hoy.
        $grand = 0.0;
        $missing = [];
        $out = [];
        foreach ($rows as $c => $r) {
            $total = round(array_sum(array_column($r['places'], 'amount')), 2);
            $rate = $r['is_base'] ? null : ExchangeRate::latest($this->companyId, $c);
            $equivalent = $r['is_base'] ? $total : ($rate ? round($rate->toBase($total), 2) : null);
            if ($equivalent === null) {
                if (abs($total) >= 0.005) {
                    $missing[] = $c;
                }
            } else {
                $grand += $equivalent;
            }
            if (!$r['is_base'] && abs($total) < 0.005 && abs($r['in']) < 0.005 && abs($r['out']) < 0.005) {
                continue; // moneda aceptada sin dinero ni movimientos
            }
            usort($r['places'], fn ($a, $b) => [$a['kind'], -$a['amount']] <=> [$b['kind'], -$b['amount']]);
            $out[] = $r + [
                'total'      => $total,
                'in'         => round($r['in'], 2),
                'out'        => round($r['out'], 2),
                'equivalent' => $equivalent,
                'rate'       => $rate ? ['label' => $rate->label($setting), 'date' => $rate->rate_date?->toDateString(), 'today' => $rate->rate_date?->isToday() ?? false] : null,
            ];
        }
        // La base primero; después las demás de mayor a menor.
        usort($out, fn ($a, $b) => [$b['is_base'], $b['equivalent'] ?? 0] <=> [$a['is_base'], $a['equivalent'] ?? 0]);

        return [
            'currencies'  => array_map(fn ($r) => array_merge($r, ['in' => round($r['in'], 2), 'out' => round($r['out'], 2)]), $out),
            'grand_total' => round($grand, 2),
            'missing'     => $missing,
            'base'        => $baseCode,
            'note'        => 'Saldos de hoy. En las cajas cerradas se muestra lo que se contó al cerrar: si ese dinero se guardó en otro lado, traspásalo a una cuenta para que figure ahí. Lo cobrado con una forma que tiene cuenta destino ya está en esa cuenta. Entró y salió es del período elegido, sin traspasos.',
        ];
    }
}
