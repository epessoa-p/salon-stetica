<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CashSession extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'cash_register_id', 'personal_id', 'opening_amount', 'closing_amount',
        'expected_amount', 'difference', 'method_totals', 'closing_count', 'status', 'opened_at', 'closed_at',
        // Multimoneda: fondo y arqueo de cada moneda adicional (la base sigue en sus columnas).
        'opening_amounts', 'closing_amounts',
        'notes', 'opened_by', 'closed_by',
    ];

    protected $casts = [
        'opening_amount' => 'decimal:2',
        'closing_amount' => 'decimal:2',
        'expected_amount' => 'decimal:2',
        'difference' => 'decimal:2',
        'method_totals' => 'array',
        'closing_count' => 'array',
        'opening_amounts' => 'array',
        'closing_amounts' => 'array',
        'opened_at' => 'datetime',
        'closed_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    public function register(): BelongsTo
    {
        // La "Caja" (cash_registers) del sistema.
        return $this->belongsTo(Caja::class, 'cash_register_id');
    }

    public function movements(): HasMany
    {
        return $this->hasMany(CashMovement::class);
    }

    public function sales(): HasMany
    {
        return $this->hasMany(Sale::class);
    }

    public function isOpen(): bool
    {
        return $this->status === 'open';
    }

    /**
     * Ingresos y egresos por forma de pago: [['code', 'method', 'cash', 'in', 'out', 'net'], ...],
     * primero lo que cuenta como efectivo. Un turno cerrado usa la foto que guardó al
     * cerrar, para que editar una forma de pago después no cambie el cierre.
     */
    public function totalsByMethod(): array
    {
        if (!$this->isOpen() && is_array($this->method_totals)) {
            return $this->method_totals;
        }

        $companyId = (int) Caja::withoutGlobalScopes()->whereKey($this->cash_register_id)->value('company_id');
        $flags = PaymentMethod::cashFlags($companyId);
        $names = PaymentMethod::allNames($companyId);
        $destinations = PaymentMethod::destinationNames($companyId);

        $sums = DB::table('cash_movements')->where('cash_session_id', $this->id)->whereNull('deleted_at')
            ->groupBy('payment_method', 'type')
            ->selectRaw('payment_method, type, SUM(amount) as total, MAX(fx_currency) as fx_currency, SUM(fx_amount) as fx_total')->get();
        $setting = CompanySetting::current($companyId);
        $drawer = self::foreignCashMethods($companyId);

        $rows = [];
        foreach ($sums as $s) {
            $code = $s->payment_method ?: PaymentMethod::CASH_CODE;
            $rows[$code] ??= [
                'code'   => $code,
                'method' => $names[$code] ?? PaymentMethod::fallbackOptions()[$code] ?? Str::title(str_replace(['_', '-'], ' ', $code)),
                'cash'   => PaymentMethod::countsAsCash($code, $flags),
                'account' => PaymentMethod::countsAsCash($code, $flags) ? null : ($destinations[$code] ?? null),
                'in'     => 0.0,
                'out'    => 0.0,
                // Forma de otra moneda: lo mismo en su moneda (no se suma al efectivo de la base).
                'fx'     => null,
                // Efectivo en otra moneda: va al cajón de esa moneda (se cuenta aparte al cerrar).
                'drawer' => $drawer[$code] ?? null,
            ];
            $rows[$code][$s->type === 'ingreso' ? 'in' : 'out'] += (float) $s->total;
            if ($s->fx_currency) {
                $rows[$code]['fx'] ??= ['currency' => $s->fx_currency, 'symbol' => $setting->symbolFor($s->fx_currency), 'in' => 0.0, 'out' => 0.0];
                $rows[$code]['fx'][$s->type === 'ingreso' ? 'in' : 'out'] += (float) $s->fx_total;
            }
        }

        $rows = array_map(function ($r) {
            if ($r['fx']) {
                $r['fx'] = ['in' => round($r['fx']['in'], 2), 'out' => round($r['fx']['out'], 2), 'net' => round($r['fx']['in'] - $r['fx']['out'], 2)] + $r['fx'];
            }

            return ['in' => round($r['in'], 2), 'out' => round($r['out'], 2), 'net' => round($r['in'] - $r['out'], 2)] + $r;
        }, array_values($rows));
        usort($rows, fn ($a, $b) => [$b['cash'], $a['method']] <=> [$a['cash'], $b['method']]);

        return $rows;
    }

    public function cashIncome(): float
    {
        return round(array_sum(array_column(array_filter($this->totalsByMethod(), fn ($r) => $r['cash']), 'in')), 2);
    }

    public function cashExpense(): float
    {
        return round(array_sum(array_column(array_filter($this->totalsByMethod(), fn ($r) => $r['cash']), 'out')), 2);
    }

    /** Lo cobrado y pagado en otras formas: se muestra, pero no se cuenta en el cajón (el efectivo en otra moneda va en su cajón). */
    public function otherMethods(): array
    {
        return array_values(array_filter($this->totalsByMethod(), fn ($r) => !$r['cash'] && empty($r['drawer'])));
    }

    /** Formas de efectivo en otra moneda, también inactivas o eliminadas: [code => moneda]. */
    public static function foreignCashMethods(int $companyId): array
    {
        return PaymentMethod::withoutGlobalScopes()->withTrashed()->where('company_id', $companyId)
            ->where('affects_cash', true)->whereNotNull('currency')->pluck('currency', 'code')->all();
    }

    /** Monedas adicionales que el salón cobra en efectivo hoy: [código => símbolo]. Se abren y se cuentan aparte. */
    public static function drawerCurrenciesFor(int $companyId): array
    {
        $setting = CompanySetting::current($companyId);
        $accepted = $setting->acceptedCurrencies();

        return PaymentMethod::withoutGlobalScopes()->where('company_id', $companyId)->where('active', true)
            ->where('affects_cash', true)->whereNotNull('currency')->pluck('currency')->unique()
            ->filter(fn ($c) => isset($accepted[$c]) && !$setting->isBaseCurrency($c))
            ->sort()->mapWithKeys(fn ($c) => [$c => $setting->symbolFor($c)])->all();
    }

    /**
     * El cajón de cada moneda adicional: [código => [currency, symbol, opening, in, out,
     * expected, counted, difference, count]], en esa moneda. Un turno cerrado usa el
     * arqueo que guardó.
     */
    public function foreignCash(): array
    {
        $companyId = (int) Caja::withoutGlobalScopes()->whereKey($this->cash_register_id)->value('company_id');
        $setting = CompanySetting::current($companyId);
        if (!$this->isOpen() && is_array($this->closing_amounts)) {
            return collect($this->closing_amounts)->map(fn ($r, $c) => $r + ['symbol' => $setting->symbolFor($c)])->all();
        }

        $methods = self::foreignCashMethods($companyId);
        $codes = array_keys(self::drawerCurrenciesFor($companyId));
        foreach (array_keys((array) $this->opening_amounts) as $c) {
            $codes[] = $c;
        }

        $sums = $methods ? DB::table('cash_movements')->where('cash_session_id', $this->id)->whereNull('deleted_at')
            ->whereIn('payment_method', array_keys($methods))
            ->groupBy('payment_method', 'type')
            ->selectRaw('payment_method, type, SUM(fx_amount) as total')->get() : collect();

        $rows = [];
        foreach (array_unique(array_merge($codes, array_values(array_intersect_key($methods, $sums->pluck('total', 'payment_method')->all())))) as $c) {
            $rows[$c] = ['currency' => $c, 'symbol' => $setting->symbolFor($c), 'opening' => round((float) (($this->opening_amounts ?? [])[$c] ?? 0), 2), 'in' => 0.0, 'out' => 0.0];
        }
        foreach ($sums as $s) {
            $c = $methods[$s->payment_method];
            $rows[$c][$s->type === 'ingreso' ? 'in' : 'out'] += (float) $s->total;
        }

        ksort($rows);

        return collect($rows)->map(fn ($r) => array_merge($r, [
            'in'         => round($r['in'], 2),
            'out'        => round($r['out'], 2),
            'expected'   => round($r['opening'] + $r['in'] - $r['out'], 2),
            'counted'    => null,
            'difference' => null,
            'count'      => null,
        ]))->all();
    }

    /** Cerrado antes de contar solo el efectivo: su esperado incluía todas las formas. */
    public function isLegacyClose(): bool
    {
        return !$this->isOpen() && $this->method_totals === null && $this->expected_amount !== null;
    }

    /** Efectivo esperado = apertura + ingresos - egresos en efectivo. Un cierre hecho conserva el suyo. */
    public function expectedBalance(): float
    {
        if (!$this->isOpen() && $this->expected_amount !== null) {
            return (float) $this->expected_amount;
        }

        return round((float) $this->opening_amount + $this->cashIncome() - $this->cashExpense(), 2);
    }

    /**
     * Cierra el turno: guarda lo contado, el esperado, la diferencia, la foto por
     * forma de pago y, si se contó por billetes y monedas, el detalle.
     * Devuelve null si ya estaba cerrado. Bloquea la fila para no cerrar dos veces.
     */
    public static function closeWithCount(int $id, float $counted, ?string $notes, ?array $count = null, array $foreign = []): ?self
    {
        return DB::transaction(function () use ($id, $counted, $notes, $count, $foreign) {
            $session = static::whereKey($id)->lockForUpdate()->first();
            if (!$session || !$session->isOpen()) {
                return null;
            }

            $totals = $session->totalsByMethod();
            $expected = $session->expectedBalance();

            // Cada moneda adicional: lo contado contra lo esperado, en esa moneda.
            $closingAmounts = [];
            foreach ($session->foreignCash() as $c => $row) {
                $got = $foreign[$c] ?? null;
                $value = $got['counted'] ?? null;
                $closingAmounts[$c] = [
                    'currency'   => $c,
                    'opening'    => $row['opening'],
                    'in'         => $row['in'],
                    'out'        => $row['out'],
                    'expected'   => $row['expected'],
                    'counted'    => $value === null ? null : round((float) $value, 2),
                    'difference' => $value === null ? null : round((float) $value - $row['expected'], 2),
                    'count'      => $got['count'] ?? null,
                ];
            }
            $session->update([
                'closing_amount'  => round($counted, 2),
                'expected_amount' => $expected,
                'difference'      => round($counted - $expected, 2),
                'method_totals'   => $totals,
                'closing_count'   => $count,
                'closing_amounts' => $closingAmounts ?: null,
                'status'          => 'closed',
                'closed_at'       => now(),
                'closed_by'       => auth()->id(),
                'notes'           => $notes ?? $session->notes,
            ]);

            return $session;
        });
    }
}
