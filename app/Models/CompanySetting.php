<?php

namespace App\Models;

use App\Support\Tenancy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Preferencias por empresa: moneda, impuestos, datos de facturación y folios.
 * Siempre se obtiene vía CompanySetting::current(); si la empresa no guardó
 * nada todavía devuelve una instancia con los valores por defecto.
 */
class CompanySetting extends Model
{
    use HasFactory;

    protected $fillable = [
        'company_id',
        'currency', 'currency_symbol',
        'tax_rate', 'tax_included', 'tax_label',
        'invoice_business_name', 'invoice_nit', 'invoice_address', 'invoice_phone', 'invoice_footer',
        'sale_prefix', 'sale_padding', 'quote_valid_days', 'receivable_default_days',
        'appointment_slot_minutes', 'attendance_tolerance_minutes', 'require_cash_session',
        'cash_close_mode', 'cash_denominations',
        'loyalty_enabled', 'loyalty_amount_per_point', 'loyalty_point_value', 'loyalty_min_redeem', 'loyalty_expiry_months',
    ];

    protected $casts = [
        'tax_rate'                 => 'decimal:2',
        'tax_included'             => 'boolean',
        'require_cash_session'     => 'boolean',
        'cash_denominations'       => 'array',
        'sale_padding'             => 'integer',
        'quote_valid_days'         => 'integer',
        'receivable_default_days'  => 'integer',
        'appointment_slot_minutes' => 'integer',
        'attendance_tolerance_minutes' => 'integer',
        'loyalty_enabled'          => 'boolean',
        'loyalty_amount_per_point' => 'decimal:2',
        'loyalty_point_value'      => 'decimal:4',
        'loyalty_min_redeem'       => 'integer',
        'loyalty_expiry_months'    => 'integer',
    ];

    protected $attributes = [
        'currency'                 => 'BOB',
        'currency_symbol'          => 'Bs',
        'tax_rate'                 => 0,
        'tax_included'             => true,
        'tax_label'                => 'IVA',
        'sale_prefix'              => 'V-',
        'sale_padding'             => 6,
        'quote_valid_days'         => 15,
        'receivable_default_days'  => 30,
        'appointment_slot_minutes' => 30,
        'attendance_tolerance_minutes' => 10,
        'require_cash_session'     => false,
        'cash_close_mode'          => 'monto',
        'loyalty_enabled'          => false,
        'loyalty_amount_per_point' => 10,
        'loyalty_point_value'      => 0.10,
        'loyalty_min_redeem'       => 100,
        'loyalty_expiry_months'    => 12,
    ];

    /** Cómo se cuenta el efectivo al cerrar caja. */
    public const CLOSE_MODES = [
        'monto'          => 'Un solo monto',
        'denominaciones' => 'Billetes y monedas',
    ];

    /** Bolivianos: billetes y monedas en circulación. */
    public const DEFAULT_DENOMINATIONS = [
        'billete' => [200, 100, 50, 20, 10],
        'moneda'  => [5, 2, 1, 0.5, 0.2, 0.1],
    ];

    /** Lista de la empresa: [['value' => 200.0, 'kind' => 'billete'], ...], de mayor a menor. */
    public function denominations(): array
    {
        $saved = $this->cash_denominations;
        $groups = is_array($saved) && isset($saved['billete'], $saved['moneda']) ? $saved : self::DEFAULT_DENOMINATIONS;

        $list = [];
        foreach (['billete', 'moneda'] as $kind) {
            foreach ($groups[$kind] as $value) {
                $list[] = ['value' => round((float) $value, 2), 'kind' => $kind];
            }
        }
        usort($list, fn ($a, $b) => $b['value'] <=> $a['value']);

        return $list;
    }

    public function countsByDenomination(): bool
    {
        return $this->cash_close_mode === 'denominaciones';
    }

    /**
     * Valida un conteo [['value' => 100, 'qty' => 3], ...] contra la lista y
     * devuelve [total, filas guardables]. Calcula en centavos: 3 × 0.10 = 0.30 exacto.
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    public function countTotal(array $count): array
    {
        $allowed = [];
        foreach ($this->denominations() as $d) {
            $allowed[(int) round($d['value'] * 100)] = $d;
        }

        $cents = 0;
        $rows = [];
        foreach ($count as $i => $row) {
            $value = is_array($row) ? ($row['value'] ?? null) : null;
            $qty = is_array($row) ? ($row['qty'] ?? null) : null;
            $key = is_numeric($value) ? (int) round($value * 100) : null;
            if ($key === null || !isset($allowed[$key])) {
                throw \Illuminate\Validation\ValidationException::withMessages(["closing_count.$i.value" => 'Esa denominación no está en la lista del salón.']);
            }
            if (!is_numeric($qty) || (int) $qty != $qty || $qty < 0) {
                throw \Illuminate\Validation\ValidationException::withMessages(["closing_count.$i.qty" => 'La cantidad debe ser un número entero, sin negativos.']);
            }
            if ((int) $qty === 0) {
                continue;
            }
            $cents += $key * (int) $qty;
            $rows[$key] = ['value' => $allowed[$key]['value'], 'kind' => $allowed[$key]['kind'], 'qty' => ($rows[$key]['qty'] ?? 0) + (int) $qty];
        }
        krsort($rows);

        return [round($cents / 100, 2), array_values($rows)];
    }

    /**
     * Lee las listas escritas por la persona («200, 100, 50»). Devuelve
     * ['billete' => [...], 'moneda' => [...]] o lanza el error del campo.
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    public static function parseDenominations($bills, $coins): array
    {
        $out = [];
        foreach (['billete' => ['bills', $bills], 'moneda' => ['coins', $coins]] as $kind => [$field, $raw]) {
            $parts = is_array($raw) ? $raw : preg_split('/[\s;,]+/', trim((string) $raw));
            $values = [];
            foreach (array_filter($parts, fn ($p) => trim((string) $p) !== '') as $p) {
                $p = str_replace(',', '.', trim((string) $p));
                if (!is_numeric($p) || (float) $p <= 0 || (float) $p > 100000 || round((float) $p, 2) != (float) $p) {
                    throw \Illuminate\Validation\ValidationException::withMessages([$field => "«{$p}» no es un valor válido: usa números mayores que 0, con hasta 2 decimales."]);
                }
                $values[] = round((float) $p, 2);
            }
            $values = array_values(array_unique($values, SORT_REGULAR));
            rsort($values);
            $out[$kind] = $values;
        }
        if (!$out['billete'] && !$out['moneda']) {
            throw \Illuminate\Validation\ValidationException::withMessages(['bills' => 'Indica al menos un billete o una moneda.']);
        }
        $all = array_merge($out['billete'], $out['moneda']);
        if (count($all) !== count(array_unique($all, SORT_REGULAR))) {
            throw \Illuminate\Validation\ValidationException::withMessages(['coins' => 'Un mismo valor no puede ser billete y moneda a la vez.']);
        }

        return $out;
    }

    /** Monedas sugeridas: código => [nombre, símbolo]. */
    public const CURRENCIES = [
        'BOB' => ['Boliviano', 'Bs'],
        'USD' => ['Dólar estadounidense', '$'],
        'ARS' => ['Peso argentino', '$'],
        'CLP' => ['Peso chileno', '$'],
        'PEN' => ['Sol peruano', 'S/'],
        'COP' => ['Peso colombiano', '$'],
        'MXN' => ['Peso mexicano', '$'],
        'EUR' => ['Euro', '€'],
    ];

    /** Caché por request para no consultar en cada vista. */
    protected static array $cache = [];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public static function current(?int $companyId = null): self
    {
        $companyId = $companyId ?? app(Tenancy::class)->id();
        $key = $companyId ?? 0;

        if (!array_key_exists($key, static::$cache)) {
            static::$cache[$key] = $companyId
                ? static::firstOrNew(['company_id' => $companyId])
                : new static();
        }

        return static::$cache[$key];
    }

    public static function forget(?int $companyId = null): void
    {
        if ($companyId === null) {
            static::$cache = [];
            return;
        }

        unset(static::$cache[$companyId]);
    }

    /** Formatea un monto con el símbolo configurado. */
    public function money($amount): string
    {
        return $this->currency_symbol . ' ' . number_format((float) $amount, 2);
    }

    /** Puntos que gana una compra: 1 punto por cada `loyalty_amount_per_point` gastado. */
    public function pointsFor(float $amount): int
    {
        $per = (float) $this->loyalty_amount_per_point;

        return $per > 0 ? (int) floor($amount / $per) : 0;
    }

    /** Dinero que valen unos puntos al canjearlos. */
    public function pointsValue(int $points): float
    {
        return round($points * (float) $this->loyalty_point_value, 2);
    }

    /** Folio de otros documentos (cotización, devolución) con el mismo relleno que las ventas. */
    public function documentFolio(string $prefix, int $consecutive): string
    {
        return $prefix . str_pad((string) $consecutive, max(1, $this->sale_padding), '0', STR_PAD_LEFT);
    }

    /** Folio siguiente a partir de un consecutivo. */
    public function folio(int $consecutive): string
    {
        return $this->sale_prefix . str_pad((string) $consecutive, max(1, $this->sale_padding), '0', STR_PAD_LEFT);
    }

    /** Impuesto sobre un monto gravado. Devuelve 0 si no hay tasa configurada. */
    public function taxOn(float $amount): float
    {
        $rate = (float) $this->tax_rate;

        if ($rate <= 0) {
            return 0.0;
        }

        return $this->tax_included
            ? round($amount - ($amount / (1 + $rate / 100)), 2)
            : round($amount * $rate / 100, 2);
    }
}
