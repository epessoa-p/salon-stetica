<?php

namespace App\Models;

use App\Support\Tenancy;
use Illuminate\Database\Eloquent\Casts\Attribute;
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
        'currency', 'currency_symbol', 'country', 'timezone',
        'tax_rate', 'tax_included', 'tax_label',
        'invoice_business_name', 'invoice_nit', 'invoice_address', 'invoice_phone', 'invoice_footer',
        'sale_prefix', 'sale_padding', 'quote_valid_days', 'receivable_default_days', 'amount_step',
        'appointment_slot_minutes', 'attendance_tolerance_minutes', 'require_cash_session',
        'cash_close_mode', 'cash_denominations',
        'loyalty_enabled', 'loyalty_amount_per_point', 'loyalty_point_value', 'loyalty_min_redeem', 'loyalty_expiry_months',
        'catalog_enabled', 'catalog_slug', 'catalog_whatsapp', 'catalog_message',
        'extra_currencies', 'commission_in_payment_currency', 'notification_groups',
        'gift_card_months', 'gift_card_amounts', 'split_payments',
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
        'catalog_enabled'          => 'boolean',
        'extra_currencies'         => 'array',
        'notification_groups'      => 'array',
        'commission_in_payment_currency' => 'boolean',
        'loyalty_amount_per_point' => 'decimal:2',
        'loyalty_point_value'      => 'decimal:4',
        'loyalty_min_redeem'       => 'integer',
        'loyalty_expiry_months'    => 'integer',
        'gift_card_months'         => 'integer',
        'split_payments'           => 'boolean',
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
        'amount_step'              => 0.01,
        'appointment_slot_minutes' => 30,
        'attendance_tolerance_minutes' => 10,
        'require_cash_session'     => false,
        'cash_close_mode'          => 'monto',
        'loyalty_enabled'          => false,
        'loyalty_amount_per_point' => 10,
        'loyalty_point_value'      => 0.10,
        'loyalty_min_redeem'       => 100,
        'loyalty_expiry_months'    => 12,
        'gift_card_months'         => 12,
        'gift_card_amounts'        => '100,200,500',
        'split_payments'           => false,
    ];

    /**
     * Todo movimiento de dinero exige una caja abierta (o una cuenta). Ya no es
     * una preferencia: siempre es verdadero, aunque la columna diga otra cosa.
     */
    protected function requireCashSession(): Attribute
    {
        return Attribute::get(fn () => true);
    }

    /**
     * Reglas de redondeo: de cuánto en cuánto se escriben los montos en la moneda
     * base (precios de venta y lo que se teclea en el punto de venta).
     * Clave = paso; valor = [nombre, ejemplos válidos, ejemplos que no se aceptan].
     */
    public const AMOUNT_STEPS = [
        '0.01' => ['Con centavos', '2.75 · 3.08 · 12.99', null],
        '0.05' => ['De 5 en 5 centavos', '2.75 · 3.05 · 12.95', '2.72 · 3.08'],
        '0.10' => ['Con décimos', '2.70 · 3.10 · 12.90', '2.75 · 3.08'],
        '0.50' => ['Enteros y medios', '2 · 2.50 · 3 · 3.50', '2.70 · 2.16 · 3.08'],
        '1'    => ['Solo enteros', '2 · 3 · 15 · 120', '2.50 · 3.08'],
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

    /**
     * Lista sugerida de cada moneda de CURRENCIES. Cada empresa la puede editar en
     * Preferencias. Una moneda que no está aquí usa la de bolivianos.
     */
    public const CURRENCY_DENOMINATIONS = [
        'BOB' => self::DEFAULT_DENOMINATIONS,
        'USD' => ['billete' => [100, 50, 20, 10, 5, 1], 'moneda' => [0.5, 0.25, 0.1, 0.05, 0.01]],
        'ARS' => ['billete' => [20000, 10000, 2000, 1000, 500, 200, 100], 'moneda' => [10, 5, 2, 1]],
        'CLP' => ['billete' => [20000, 10000, 5000, 2000, 1000], 'moneda' => [500, 100, 50, 10]],
        'PEN' => ['billete' => [200, 100, 50, 20, 10], 'moneda' => [5, 2, 1, 0.5, 0.2, 0.1]],
        'COP' => ['billete' => [100000, 50000, 20000, 10000, 5000, 2000], 'moneda' => [1000, 500, 200, 100, 50]],
        'MXN' => ['billete' => [1000, 500, 200, 100, 50, 20], 'moneda' => [10, 5, 2, 1, 0.5]],
        'EUR' => ['billete' => [200, 100, 50, 20, 10, 5], 'moneda' => [2, 1, 0.5, 0.2, 0.1, 0.05, 0.02, 0.01]],
        'VES' => ['billete' => [200, 100, 50, 20, 10, 5], 'moneda' => [1, 0.5]],
        'PYG' => ['billete' => [100000, 50000, 20000, 10000, 5000, 2000], 'moneda' => [1000, 500, 100, 50]],
        'UYU' => ['billete' => [2000, 1000, 500, 200, 100, 50, 20], 'moneda' => [10, 5, 2, 1]],
    ];

    /**
     * Países con su moneda y zona horaria sugeridas (se pueden cambiar).
     * Código ISO => [nombre, moneda, zona horaria].
     */
    public const COUNTRIES = [
        'AR' => ['Argentina', 'ARS', 'America/Argentina/Buenos_Aires'],
        'BO' => ['Bolivia', 'BOB', 'America/La_Paz'],
        'CL' => ['Chile', 'CLP', 'America/Santiago'],
        'CO' => ['Colombia', 'COP', 'America/Bogota'],
        'EC' => ['Ecuador', 'USD', 'America/Guayaquil'],
        'ES' => ['España', 'EUR', 'Europe/Madrid'],
        'US' => ['Estados Unidos', 'USD', 'America/New_York'],
        'MX' => ['México', 'MXN', 'America/Mexico_City'],
        'PA' => ['Panamá', 'USD', 'America/Panama'],
        'PY' => ['Paraguay', 'PYG', 'America/Asuncion'],
        'PE' => ['Perú', 'PEN', 'America/Lima'],
        'UY' => ['Uruguay', 'UYU', 'America/Montevideo'],
        'VE' => ['Venezuela', 'VES', 'America/Caracas'],
    ];

    /**
     * Zona horaria del salón. Sin configurar (empresas anteriores) o inválida:
     * la del sistema (America/La_Paz).
     */
    public function timezoneName(): string
    {
        $tz = $this->timezone;

        return $tz && in_array($tz, \DateTimeZone::listIdentifiers(), true) ? $tz : Tenancy::defaultTimezone();
    }

    /** Zonas para elegir (América, Europa y Atlántico), con su diferencia con UTC de hoy. */
    public static function timezoneOptions(): array
    {
        static $options = null;

        if ($options === null) {
            $options = [];
            $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
            foreach (\DateTimeZone::listIdentifiers(\DateTimeZone::AMERICA | \DateTimeZone::EUROPE | \DateTimeZone::ATLANTIC) as $id) {
                $offset = (new \DateTimeZone($id))->getOffset($now);
                $options[$id] = str_replace('_', ' ', $id) . ' (UTC' . ($offset < 0 ? '−' : '+') . gmdate('H:i', abs($offset)) . ')';
            }
        }

        return $options;
    }

    /** Lista sugerida para una moneda. */
    public static function defaultDenominationsFor(?string $currency): array
    {
        $code = strtoupper((string) $currency);
        // Primero el catálogo (Plataforma › Monedas); si no, la lista de siempre.
        $fromCatalog = Currency::catalog()->get($code)?->denominations();

        return $fromCatalog ?? self::CURRENCY_DENOMINATIONS[$code] ?? self::DEFAULT_DENOMINATIONS;
    }

    /**
     * Qué guardar: si la lista es la sugerida de la moneda (la anterior o la nueva),
     * null, para que siga a la moneda si esta cambia; si no, la lista propia.
     */
    public static function denominationsToStore(array $parsed, ?string $currency, ?string $previousCurrency = null): ?array
    {
        $same = fn (array $a, array $b) => array_map('floatval', $a['billete']) == array_map('floatval', $b['billete'])
            && array_map('floatval', $a['moneda']) == array_map('floatval', $b['moneda']);

        foreach (array_unique(array_filter([$currency, $previousCurrency])) as $code) {
            if ($same($parsed, self::defaultDenominationsFor($code))) {
                return null;
            }
        }

        return $parsed;
    }

    /** Lista de la empresa: [['value' => 200.0, 'kind' => 'billete'], ...], de mayor a menor. */
    public function denominations(): array
    {
        $saved = $this->cash_denominations;
        $groups = is_array($saved) && isset($saved['billete'], $saved['moneda']) ? $saved : self::defaultDenominationsFor($this->currency);

        $list = [];
        foreach (['billete', 'moneda'] as $kind) {
            foreach ($groups[$kind] as $value) {
                $list[] = ['value' => round((float) $value, 2), 'kind' => $kind];
            }
        }
        usort($list, fn ($a, $b) => $b['value'] <=> $a['value']);

        return $list;
    }

    /** Billetes y monedas de una moneda: la base usa la lista del salón; otra, la del catálogo (USDT no tiene). */
    public function denominationsFor(?string $currency): array
    {
        if (!$currency || $this->isBaseCurrency($currency)) {
            return $this->denominations();
        }

        // Una moneda solo de cobro (USDT) no tiene billetes: se cuenta con un monto.
        $catalog = Currency::catalog()->get(strtoupper($currency));
        $groups = $catalog && !$catalog->can_be_base ? [] : self::defaultDenominationsFor($currency);
        $list = [];
        foreach (['billete', 'moneda'] as $kind) {
            foreach ($groups[$kind] ?? [] as $value) {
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
    public function countTotal(array $count, ?string $currency = null): array
    {
        $allowed = [];
        foreach ($this->denominationsFor($currency) as $d) {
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
        'VES' => ['Bolívar venezolano', 'Bs.'],
        'PYG' => ['Guaraní paraguayo', '₲'],
        'UYU' => ['Peso uruguayo', '$U'],
    ];

    /**
     * Monedas que se aceptan para cobrar pero no pueden ser la moneda base
     * del salón (no tienen billetes para el cierre de caja), p. ej. cripto.
     */
    public const PAYMENT_ONLY_CURRENCIES = [
        'USDT' => ['Tether (USDT)', 'USDT'],
    ];

    /**
     * Monedas activas del catálogo (Plataforma › Monedas): código => [nombre, símbolo].
     * Si el catálogo aún no existe, las de siempre.
     */
    public static function allCurrencies(): array
    {
        $catalog = Currency::catalog();
        if ($catalog->isEmpty()) {
            return self::CURRENCIES + self::PAYMENT_ONLY_CURRENCIES;
        }

        return $catalog->where('active', true)->map(fn (Currency $c) => [$c->name, $c->symbol])->all();
    }

    /** Monedas activas que pueden ser la moneda base de un salón: código => [nombre, símbolo]. */
    public static function baseCurrencies(): array
    {
        $catalog = Currency::catalog();
        if ($catalog->isEmpty()) {
            return self::CURRENCIES;
        }

        return $catalog->where('active', true)->where('can_be_base', true)->map(fn (Currency $c) => [$c->name, $c->symbol])->all();
    }

    /** [nombre, símbolo] de cualquier moneda, también inactiva (para lo ya registrado). */
    protected static function currencyInfo(?string $code): ?array
    {
        $code = strtoupper((string) $code);
        $c = Currency::catalog()->get($code);

        return $c ? [$c->name, $c->symbol] : ((self::CURRENCIES + self::PAYMENT_ONLY_CURRENCIES)[$code] ?? null);
    }

    /** Nombre de una moneda («Dólar estadounidense»), o el código si no se conoce. */
    public static function currencyName(?string $code): string
    {
        return self::currencyInfo($code)[0] ?? (string) $code;
    }

    /** Símbolo de una moneda del catálogo, o el código si no se conoce. */
    public static function currencySymbol(?string $code): string
    {
        return self::currencyInfo($code)[1] ?? strtoupper((string) $code);
    }

    /** Monedas adicionales que acepta el salón (sin la base), en orden y sin repetir. */
    public function extraCurrencies(): array
    {
        $all = self::allCurrencies();
        $codes = array_map(fn ($c) => strtoupper(trim((string) $c)), (array) ($this->extra_currencies ?? []));

        return array_values(array_unique(array_filter($codes, fn ($c) => isset($all[$c]) && $c !== strtoupper((string) $this->currency))));
    }

    /** ¿El POS permite repartir un cobro entre varias formas de pago? (con multimoneda, siempre) */
    public function allowsSplitPayments(): bool
    {
        return (bool) $this->split_payments || $this->isMultiCurrency();
    }

    /** ¿El salón cobra en más de una moneda? */
    public function isMultiCurrency(): bool
    {
        return $this->extraCurrencies() !== [];
    }

    /** Grupos de avisos de la campanita: clave => [nombre, qué avisa]. */
    public const NOTIFICATION_GROUPS = [
        'stock'    => ['Stock', 'Productos con stock bajo o agotados.'],
        'agenda'   => ['Agenda y cobros', 'Citas atendidas sin cobrar y citas de hoy o mañana sin confirmar.'],
        'dinero'   => ['Caja y dinero', 'Cajas abiertas desde otro día, cuentas por cobrar y por pagar vencidas, tipo de cambio del día.'],
        'clientes' => ['Clientes y suscripción', 'Cumpleaños de hoy y vencimiento de la suscripción de Glamora.'],
    ];

    /** ¿El salón tiene encendido ese grupo de avisos? (sin configurar = todos encendidos) */
    public function notificationGroupOn(string $group): bool
    {
        return ($this->notification_groups[$group] ?? true) !== false;
    }

    /** La moneda base y las adicionales: [código => nombre]. */
    public function acceptedCurrencies(): array
    {
        $base = strtoupper((string) ($this->currency ?: 'BOB'));
        $list = [$base => self::currencyName($base)];
        foreach ($this->extraCurrencies() as $code) {
            $list[$code] = self::currencyName($code);
        }

        return $list;
    }

    /**
     * Moneda a guardar en una forma de pago, cuenta o movimiento: null si es
     * la base (o vacía), el código en mayúsculas si es otra.
     */
    public static function normalizeCurrency(int $companyId, ?string $code): ?string
    {
        $code = strtoupper(trim((string) $code));

        return $code === '' || static::current($companyId)->isBaseCurrency($code) ? null : $code;
    }

    /** ¿Ese código es la moneda base? (null también: lo antiguo está en la base). */
    public function isBaseCurrency(?string $code): bool
    {
        return $code === null || $code === '' || strtoupper($code) === strtoupper((string) $this->currency);
    }

    /** Símbolo para mostrar montos de esa moneda: el configurado para la base, el de la lista para las demás. */
    public function symbolFor(?string $code): string
    {
        if ($this->isBaseCurrency($code)) {
            return (string) ($this->currency_symbol ?: $this->currency);
        }

        return self::currencySymbol($code);
    }

    /** Caché por request para no consultar en cada vista. */
    protected static array $cache = [];

    /** Palabras que no pueden usarse como enlace del catálogo. */
    public const RESERVED_SLUGS = ["admin", "api", "login", "logout", "catalogo", "storage", "dashboard", "glamora", "public", "assets"];

    /** Enlace público del catálogo, o null si no tiene uno. */
    public function catalogUrl(): ?string
    {
        return $this->catalog_slug ? route("public-catalog.show", $this->catalog_slug) : null;
    }

    /** ¿El catálogo está publicado y tiene enlace? */
    public function catalogPublished(): bool
    {
        return $this->catalog_enabled && $this->catalog_slug;
    }

    /** Número para «Consultar por WhatsApp» (solo dígitos), o null. */
    public function catalogWhatsappNumber(): ?string
    {
        $raw = $this->catalog_whatsapp ?: $this->company?->phone;
        $digits = preg_replace("/\D+/", "", (string) $raw);
        if ($digits === "") {
            return null;
        }
        // Número local de Bolivia (8 dígitos que empiezan en 6 o 7): agrega el código de país.
        if (strlen($digits) === 8 && in_array($digits[0], ["6", "7"], true) && ($this->country ?: "BO") === "BO") {
            $digits = "591" . $digits;
        }
        return $digits;
    }

    /** Enlace sugerido a partir del nombre de la empresa, libre y no reservado. */
    public static function suggestCatalogSlug(Company $company): string
    {
        $base = \Illuminate\Support\Str::slug($company->name) ?: "salon";
        $base = substr($base, 0, 70);
        if (in_array($base, self::RESERVED_SLUGS, true)) {
            $base .= "-salon";
        }
        $slug = $base;
        $i = 2;
        while (static::where("catalog_slug", $slug)->where("company_id", "!=", $company->id)->exists()) {
            $slug = $base . "-" . $i++;
        }
        return $slug;
    }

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

    /** Paso de los montos (0.01, 0.05, 0.10, 0.50 o 1). Un valor desconocido vuelve a centavos. */
    public function amountStep(): float
    {
        return static::stepKey($this->amount_step) !== null ? (float) $this->amount_step : 0.01;
    }

    /** Clave de AMOUNT_STEPS para un paso (0.5 → '0.50'), o null si no es ninguno de ellos. */
    public static function stepKey($step): ?string
    {
        foreach (array_keys(static::AMOUNT_STEPS) as $key) {
            if (abs((float) $key - (float) $step) < 0.0001) {
                return (string) $key;
            }
        }

        return null;
    }

    /** El paso para el atributo step de un input (0.5 → "0.5", 1 → "1"). */
    public function stepAttr(): string
    {
        return rtrim(rtrim(number_format($this->amountStep(), 2, '.', ''), '0'), '.');
    }

    /** ¿El monto respeta la regla? Se compara en centavos para evitar errores de coma flotante. */
    public function fitsStep($amount): bool
    {
        return static::fits($amount, $this->amountStep());
    }

    public static function fits($amount, float $step): bool
    {
        $cents = (int) round(abs((float) $amount) * 100);

        return $cents % max(1, (int) round($step * 100)) === 0;
    }

    /** La regla en palabras, para ayudas y mensajes: «Enteros y medios (ej.: 2 · 2.50 · 3 · 3.50)». */
    public function stepHint(): string
    {
        [$name, $examples] = static::AMOUNT_STEPS[static::stepKey($this->amountStep()) ?? '0.01'];

        return $name . ' (ej.: ' . $examples . ')';
    }

    /** Formatea un monto con el símbolo configurado. */
    /** Montos rápidos para vender gift cards (los de Preferencias, válidos y sin repetir). */
    public function giftCardAmounts(): array
    {
        return collect(explode(',', (string) $this->gift_card_amounts))
            ->map(fn ($v) => round((float) trim($v), 2))
            ->filter(fn ($v) => $v > 0)->unique()->sort()->values()->all();
    }

    /** Vencimiento que se propone al vender una gift card hoy (null = no vence). */
    public function giftCardExpiry(): ?\Illuminate\Support\Carbon
    {
        $months = (int) $this->gift_card_months;

        return $months > 0 ? today()->addMonthsNoOverflow($months) : null;
    }

    public function money($amount): string
    {
        return trim($this->symbolFor(null) . ' ' . number_format((float) $amount, 2));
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
