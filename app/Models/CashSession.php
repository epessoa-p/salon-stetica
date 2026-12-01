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
        'notes', 'opened_by', 'closed_by',
    ];

    protected $casts = [
        'opening_amount' => 'decimal:2',
        'closing_amount' => 'decimal:2',
        'expected_amount' => 'decimal:2',
        'difference' => 'decimal:2',
        'method_totals' => 'array',
        'closing_count' => 'array',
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
            ->selectRaw('payment_method, type, SUM(amount) as total')->get();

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
            ];
            $rows[$code][$s->type === 'ingreso' ? 'in' : 'out'] += (float) $s->total;
        }

        $rows = array_map(fn ($r) => ['in' => round($r['in'], 2), 'out' => round($r['out'], 2), 'net' => round($r['in'] - $r['out'], 2)] + $r, array_values($rows));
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

    /** Lo cobrado y pagado en otras formas: se muestra, pero no se cuenta en el cajón. */
    public function otherMethods(): array
    {
        return array_values(array_filter($this->totalsByMethod(), fn ($r) => !$r['cash']));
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
    public static function closeWithCount(int $id, float $counted, ?string $notes, ?array $count = null): ?self
    {
        return DB::transaction(function () use ($id, $counted, $notes, $count) {
            $session = static::whereKey($id)->lockForUpdate()->first();
            if (!$session || !$session->isOpen()) {
                return null;
            }

            $totals = $session->totalsByMethod();
            $expected = $session->expectedBalance();
            $session->update([
                'closing_amount'  => round($counted, 2),
                'expected_amount' => $expected,
                'difference'      => round($counted - $expected, 2),
                'method_totals'   => $totals,
                'closing_count'   => $count,
                'status'          => 'closed',
                'closed_at'       => now(),
                'closed_by'       => auth()->id(),
                'notes'           => $notes ?? $session->notes,
            ]);

            return $session;
        });
    }
}
