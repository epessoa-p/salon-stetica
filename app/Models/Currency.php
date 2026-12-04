<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Catálogo de monedas de la plataforma (Plataforma › Monedas). Lo administra
 * el super admin; cada salón elige de aquí su moneda base y las que acepta
 * (eso se guarda en sus preferencias).
 *
 * - can_be_base: puede ser la moneda base de un salón; necesita sus billetes
 *   y monedas (bills, coins) para el cierre de caja.
 * - Sin can_be_base es solo de cobro (p. ej. USDT).
 */
class Currency extends Model
{
    protected $fillable = ['code', 'name', 'symbol', 'can_be_base', 'bills', 'coins', 'active', 'sort_order'];

    protected $casts = [
        'can_be_base' => 'boolean',
        'active'      => 'boolean',
        'bills'       => 'array',
        'coins'       => 'array',
        'sort_order'  => 'integer',
    ];

    /** Caché por request del catálogo completo (también las inactivas). */
    protected static ?Collection $catalog = null;

    protected static function booted(): void
    {
        // El código identifica la moneda en salones, formas de pago y cuentas: no cambia.
        static::saving(function (self $currency) {
            if ($currency->exists && $currency->isDirty('code')) {
                $currency->code = $currency->getOriginal('code');
            }
            $currency->code = strtoupper(trim((string) $currency->code));
        });
        static::saved(fn () => static::forget());
        static::deleted(fn () => static::forget());
    }

    /** Todas las monedas, ordenadas (vacía si la tabla aún no existe: se usan las de siempre). */
    public static function catalog(): Collection
    {
        if (static::$catalog === null) {
            try {
                static::$catalog = Schema::hasTable('currencies')
                    ? static::query()->orderBy('sort_order')->orderBy('code')->get()->keyBy('code')
                    : collect();
            } catch (\Throwable) {
                static::$catalog = collect();
            }
        }

        return static::$catalog;
    }

    public static function forget(): void
    {
        static::$catalog = null;
    }

    /** Billetes y monedas para el cierre de caja, o null si no tiene. */
    public function denominations(): ?array
    {
        $bills = array_values((array) ($this->bills ?? []));
        $coins = array_values((array) ($this->coins ?? []));

        return $bills || $coins ? ['billete' => $bills, 'moneda' => $coins] : null;
    }

    /**
     * Dónde se usa: salones que la tienen como base o la aceptan, formas de
     * pago, cuentas y tipos de cambio. Para no desactivarla si está en uso.
     */
    public function usage(): array
    {
        $code = $this->code;

        return [
            'base'     => DB::table('company_settings')->where('currency', $code)->count(),
            'extra'    => DB::table('company_settings')->where('extra_currencies', 'like', '%"' . $code . '"%')->count(),
            'methods'  => DB::table('payment_methods')->whereNull('deleted_at')->where('currency', $code)->count(),
            'accounts' => DB::table('financial_accounts')->whereNull('deleted_at')->where('currency', $code)->count(),
        ];
    }

    public function inUse(): bool
    {
        return array_sum($this->usage()) > 0;
    }
}
