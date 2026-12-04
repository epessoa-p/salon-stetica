<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Support\Tenancy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use DomainException;
use Illuminate\Support\Str;

class PaymentMethod extends Model
{
    use BelongsToCompany, HasFactory, SoftDeletes;

    protected $fillable = [
        'company_id', 'name', 'code', 'icon', 'affects_cash', 'financial_account_id', 'currency',
        'is_default', 'active', 'sort_order', 'created_by',
    ];

    protected $casts = [
        'affects_cash' => 'boolean',
        'is_default'   => 'boolean',
        'active'       => 'boolean',
        'deleted_at'   => 'datetime',
    ];

    /**
     * Catálogo mínimo usado cuando la empresa todavía no configuró sus métodos.
     * Mantiene el comportamiento histórico del POS y de la caja.
     */
    public const FALLBACK = [
        'efectivo'      => ['Efectivo', 'bi-cash-coin', true],
        'qr'            => ['QR', 'bi-qr-code', false],
        'tarjeta'       => ['Tarjeta', 'bi-credit-card', false],
        'transferencia' => ['Transferencia', 'bi-bank', false],
        'billetera'     => ['Billetera móvil', 'bi-phone', false],
    ];

    /** El efectivo: siempre habilitado y siempre cuenta en el cierre de caja. */
    public const CASH_CODE = 'efectivo';

    protected static function booted(): void
    {
        static::saving(function (self $method) {
            // El código identifica las ventas y movimientos ya registrados: no cambia.
            if ($method->exists && $method->isDirty('code')) {
                $method->code = $method->getOriginal('code');
            }
            if ($method->isSystem()) {
                $method->active = true;
                $method->affects_cash = true;
                $method->currency = null; // el Efectivo es siempre de la moneda base
            }
            // Moneda: null = la base. Una vez usada queda fija, para no mezclar el historial.
            if ($method->company_id) {
                $method->currency = CompanySetting::normalizeCurrency((int) $method->company_id, $method->currency);
            }
            if ($method->exists && $method->isDirty('currency') && $method->hasMovements()) {
                $method->currency = $method->getOriginal('currency');
            }
            // Lo que cuenta como efectivo está en el cajón: no va a ninguna cuenta.
            if ($method->affects_cash) {
                $method->financial_account_id = null;
            }
        });

        static::deleting(function (self $method) {
            if ($method->isSystem()) {
                throw new DomainException('El efectivo no se puede eliminar: está siempre habilitado.');
            }
        });
    }

    /** ¿Ya se cobró o pagó con esta forma? (entonces su moneda no cambia). */
    public function hasMovements(): bool
    {
        $code = $this->getOriginal('code') ?: $this->code;

        return \Illuminate\Support\Facades\DB::table('cash_movements')->where('company_id', $this->company_id)->where('payment_method', $code)->exists()
            || \Illuminate\Support\Facades\DB::table('sales')->where('company_id', $this->company_id)->where('payment_method', $code)->exists()
            || \Illuminate\Support\Facades\DB::table('sale_payments')->where('company_id', $this->company_id)->where('payment_method', $code)->exists();
    }

    /** Moneda de una forma de pago (null = la base), aunque esté inactiva. */
    public static function currencyOf(int $companyId, ?string $code): ?string
    {
        return static::currencies($companyId)[$code ?: self::CASH_CODE] ?? null;
    }

    /** [code => moneda] de las formas en otra moneda (las de la base no aparecen). */
    public static function currencies(int $companyId): array
    {
        return static::withoutGlobalScopes()->where('company_id', $companyId)->whereNotNull('currency')
            ->pluck('currency', 'code')->all();
    }

    /**
     * Formas activas con su moneda: [code => ['name' => …, 'currency' => código|null]].
     * Para el cobro en varias monedas.
     */
    public static function optionsWithCurrency(?int $companyId = null): array
    {
        $companyId = $companyId ?? app(Tenancy::class)->id();
        if (!$companyId) {
            return array_map(fn ($name) => ['name' => $name, 'currency' => null], self::fallbackOptions());
        }

        $rows = static::withoutGlobalScopes()->where('company_id', $companyId)->where('active', true)
            ->orderBy('sort_order')->orderBy('name')->get(['code', 'name', 'currency']);

        return $rows->isEmpty()
            ? array_map(fn ($name) => ['name' => $name, 'currency' => null], self::fallbackOptions())
            : $rows->mapWithKeys(fn ($m) => [$m->code => ['name' => $m->name, 'currency' => $m->currency]])->all();
    }

    public function isSystem(): bool
    {
        return $this->code === self::CASH_CODE;
    }

    /**
     * Qué formas cuentan como efectivo en la empresa: [code => bool]. Incluye
     * las inactivas y eliminadas, porque sus movimientos siguen en los turnos.
     */
    public static function cashFlags(int $companyId): array
    {
        // Lo que está en otra moneda no se suma al efectivo de la moneda base:
        // se muestra aparte, con su monto en su moneda (el conteo por moneda llega
        // con la caja multimoneda).
        return static::withoutGlobalScopes()->withTrashed()->where('company_id', $companyId)
            ->orderByRaw('deleted_at IS NULL')
            ->get(['code', 'affects_cash', 'currency'])
            ->mapWithKeys(fn ($m) => [$m->code => (bool) $m->affects_cash && !$m->currency])->all();
    }

    /** Un pago sin forma es efectivo; uno de forma desconocida, no. */
    public static function countsAsCash(?string $code, array $flags): bool
    {
        $code = $code ?: self::CASH_CODE;
        if ($code === self::CASH_CODE) {
            return true;
        }

        return $flags[$code] ?? (bool) (self::FALLBACK[$code][2] ?? false);
    }

    /** Nombres de todas las formas, también inactivas o eliminadas: [code => name]. */
    public static function allNames(int $companyId): array
    {
        return static::withoutGlobalScopes()->withTrashed()->where('company_id', $companyId)
            ->orderByRaw('deleted_at IS NULL')
            ->pluck('name', 'code')->all();
    }

    /** Crea la forma, o la recupera si se había eliminado con ese mismo código. */
    public static function createOrRestore(array $attributes): self
    {
        $trashed = static::withoutGlobalScopes()->onlyTrashed()
            ->where('company_id', $attributes['company_id'])->where('code', $attributes['code'])->first();

        if (!$trashed) {
            return static::create($attributes);
        }

        $trashed->restore();
        $trashed->fill($attributes)->save();

        return $trashed;
    }

    /** Siempre hay una predeterminada activa: si no, pasa a ser el efectivo. */
    public static function ensureDefault(int $companyId): void
    {
        $query = fn () => static::withoutGlobalScopes()->where('company_id', $companyId);
        if ($query()->where('is_default', true)->where('active', true)->exists()) {
            return;
        }

        $query()->where('is_default', true)->update(['is_default' => false]);
        $query()->where('code', self::CASH_CODE)->update(['is_default' => true]);
    }

    /** Cuenta de Tesorería a la que va lo cobrado o pagado con esta forma. */
    public function account(): BelongsTo
    {
        return $this->belongsTo(FinancialAccount::class, 'financial_account_id')->withoutGlobalScopes();
    }

    /**
     * Cuenta destino activa de una forma (también si la forma está inactiva,
     * para que la anulación de un cobro viejo vuelva a la misma cuenta).
     */
    public static function destinationFor(int $companyId, ?string $code): ?FinancialAccount
    {
        $accountId = static::withoutGlobalScopes()->where('company_id', $companyId)
            ->where('code', $code ?: self::CASH_CODE)->where('affects_cash', false)
            ->value('financial_account_id');

        return $accountId
            ? FinancialAccount::withoutGlobalScopes()->where('company_id', $companyId)->where('active', true)->find($accountId)
            : null;
    }

    /** Nombre de la cuenta destino de cada forma: [code => nombre]. */
    public static function destinationNames(int $companyId): array
    {
        return static::withoutGlobalScopes()->where('payment_methods.company_id', $companyId)->whereNotNull('payment_methods.financial_account_id')->whereNull('payment_methods.deleted_at')
            ->join('financial_accounts as fa', 'fa.id', '=', 'payment_methods.financial_account_id')
            ->whereNull('fa.deleted_at')->where('fa.active', true)
            ->pluck('fa.name', 'payment_methods.code')->all();
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /** Iconos sugeridos para el formulario. */
    public static function iconOptions(): array
    {
        return [
            'bi-cash-coin'              => 'Efectivo',
            'bi-credit-card'            => 'Tarjeta',
            'bi-bank'                   => 'Banco / Transferencia',
            'bi-qr-code'                => 'QR',
            'bi-wallet2'                => 'Billetera digital',
            'bi-phone'                  => 'Pago por celular',
            'bi-ticket-perforated'      => 'Vale / Cupón',
            'bi-credit-card-2-front'    => 'Genérico',
        ];
    }

    /**
     * Métodos activos de la empresa como [code => name].
     * Si la empresa no tiene ninguno configurado devuelve el catálogo base.
     */
    public static function optionsFor(?int $companyId = null): array
    {
        $companyId = $companyId ?? app(Tenancy::class)->id();

        if (!$companyId) {
            return self::fallbackOptions();
        }

        $options = static::withoutGlobalScopes()
            ->where('company_id', $companyId)
            ->where('active', true)
            ->whereNull('currency') // las de otra moneda se cobran con optionsWithCurrency()
            ->orderBy('sort_order')
            ->orderBy('name')
            ->pluck('name', 'code')
            ->all();

        return $options ?: self::fallbackOptions();
    }

    public static function fallbackOptions(): array
    {
        return array_map(fn ($m) => $m[0], self::FALLBACK);
    }

    /** Código del método marcado como predeterminado (o el primero disponible). */
    public static function defaultCodeFor(?int $companyId = null): string
    {
        $companyId = $companyId ?? app(Tenancy::class)->id();

        if ($companyId) {
            $default = static::withoutGlobalScopes()
                ->where('company_id', $companyId)
                ->where('active', true)
                ->where('is_default', true)
                ->value('code');

            if ($default) {
                return $default;
            }
        }

        return (string) array_key_first(self::optionsFor($companyId));
    }

    /** Etiqueta legible de un código, aunque el método ya no exista. */
    public static function label(?string $code, ?int $companyId = null): string
    {
        if (!$code) {
            return '-';
        }

        $companyId = $companyId ?? app(Tenancy::class)->id();

        return ($companyId ? self::allNames($companyId)[$code] ?? null : null)
            ?? self::fallbackOptions()[$code]
            ?? Str::title(str_replace(['_', '-'], ' ', $code));
    }

    /** Siembra el catálogo base para una empresa que aún no tiene métodos. */
    public static function seedDefaultsFor(int $companyId): void
    {
        if (static::withoutGlobalScopes()->where('company_id', $companyId)->exists()) {
            return;
        }

        $order = 0;
        foreach (self::FALLBACK as $code => [$name, $icon, $affectsCash]) {
            static::withoutGlobalScopes()->create([
                'company_id'   => $companyId,
                'name'         => $name,
                'code'         => $code,
                'icon'         => $icon,
                'affects_cash' => $affectsCash,
                'is_default'   => $code === 'efectivo',
                'active'       => true,
                'sort_order'   => $order += 10,
            ]);
        }
    }
}
