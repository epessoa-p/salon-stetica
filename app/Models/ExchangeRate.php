<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

/**
 * Tipo de cambio de una moneda adicional en un día, respecto de la moneda
 * base del salón. Se carga a mano cada día; se sugiere el del día anterior.
 *
 * - rate: cuánto vale 1 unidad de la moneda, en la moneda base.
 * - quoted_as / quoted_value: el valor tal como se cargó, para mostrarlo
 *   igual y convertir sin redondeos:
 *     'foreign' → 1 [moneda] = quoted_value [base]   (p. ej. 1 USD = 36,50 Bs)
 *     'base'    → 1 [base]   = quoted_value [moneda] (p. ej. 1 USD = 36,50 VES si la base es USD)
 */
class ExchangeRate extends Model
{
    use BelongsToCompany;

    protected $fillable = ['company_id', 'currency', 'rate_date', 'rate', 'quoted_as', 'quoted_value', 'created_by'];

    protected $casts = [
        'rate_date'    => 'date',
        'rate'         => 'float',
        'quoted_value' => 'float',
    ];

    /** El cargado para ese día exacto (por defecto, hoy del salón). */
    public static function forDay(int $companyId, string $currency, $date = null): ?self
    {
        return static::withoutGlobalScopes()
            ->where('company_id', $companyId)
            ->where('currency', strtoupper($currency))
            ->whereDate('rate_date', Carbon::parse($date ?? today())->toDateString())
            ->first();
    }

    /** El último cargado antes de ese día: la sugerencia («el de ayer»). */
    public static function suggestion(int $companyId, string $currency, $date = null): ?self
    {
        return static::withoutGlobalScopes()
            ->where('company_id', $companyId)
            ->where('currency', strtoupper($currency))
            ->whereDate('rate_date', '<', Carbon::parse($date ?? today())->toDateString())
            ->orderByDesc('rate_date')
            ->first();
    }

    /** El de ese día o, si no hay, el último anterior. */
    public static function latest(int $companyId, string $currency, $date = null): ?self
    {
        return static::forDay($companyId, $currency, $date) ?? static::suggestion($companyId, $currency, $date);
    }

    /**
     * Carga (o corrige) el tipo de cambio de un día.
     * $quotedAs 'foreign': 1 moneda = $value base; 'base': 1 base = $value moneda.
     */
    public static function setFor(int $companyId, string $currency, float $value, string $quotedAs = 'foreign', $date = null, ?int $userId = null): self
    {
        if ($value <= 0) {
            throw new \DomainException('El tipo de cambio debe ser mayor que cero.');
        }
        $quotedAs = $quotedAs === 'base' ? 'base' : 'foreign';
        $rate = $quotedAs === 'foreign' ? $value : 1 / $value;

        return static::withoutGlobalScopes()->updateOrCreate(
            ['company_id' => $companyId, 'currency' => strtoupper($currency), 'rate_date' => Carbon::parse($date ?? today())->toDateString()],
            ['rate' => round($rate, 8), 'quoted_as' => $quotedAs, 'quoted_value' => round($value, 8), 'created_by' => $userId ?? auth()->id()]
        );
    }

    /** Monto en esta moneda → moneda base (2 decimales). */
    public function toBase(float $amount): float
    {
        return $this->quoted_as === 'base' && $this->quoted_value
            ? round($amount / $this->quoted_value, 2)
            : round($amount * ($this->quoted_value ?: $this->rate), 2);
    }

    /** Monto en moneda base → esta moneda (2 decimales). */
    public function fromBase(float $amount): float
    {
        return $this->quoted_as === 'base' && $this->quoted_value
            ? round($amount * $this->quoted_value, 2)
            : round($amount / ($this->quoted_value ?: $this->rate), 2);
    }

    /**
     * Cómo leerlo: siempre «1 [la más fuerte] = X [la más débil]», para no
     * escribir 0,0274. Devuelve ['from' => código, 'to' => código, 'value' => float].
     */
    public static function quote(float $rate, string $currency, string $base): array
    {
        return $rate >= 1
            ? ['from' => strtoupper($currency), 'to' => strtoupper($base), 'value' => $rate, 'quoted_as' => 'foreign']
            : ['from' => strtoupper($base), 'to' => strtoupper($currency), 'value' => round(1 / $rate, 8), 'quoted_as' => 'base'];
    }

    /** La forma de leer este tipo de cambio, en el sentido en que se cargó. */
    public function display(string $base): array
    {
        if ($this->quoted_value) {
            return $this->quoted_as === 'base'
                ? ['from' => strtoupper($base), 'to' => $this->currency, 'value' => $this->quoted_value, 'quoted_as' => 'base']
                : ['from' => $this->currency, 'to' => strtoupper($base), 'value' => $this->quoted_value, 'quoted_as' => 'foreign'];
        }

        return static::quote($this->rate, $this->currency, $base);
    }

    /** «1 USD = 36,50 Bs» */
    public function label(CompanySetting $setting): string
    {
        $q = $this->display((string) $setting->currency);

        return '1 ' . $q['from'] . ' = ' . static::formatValue($q['value']) . ' ' . $setting->symbolFor($q['to']);
    }

    /** Hasta 4 decimales, sin ceros de sobra: 36,5 · 0,0274 · 1.250 */
    public static function formatValue(float $value): string
    {
        $text = number_format($value, 4, ',', '.');

        return rtrim(rtrim($text, '0'), ',');
    }
}
