<?php

namespace App\Services;

use App\Models\CompanySetting;
use App\Models\ExchangeRate;
use Carbon\Carbon;

/**
 * Tipos de cambio del salón: lo que muestran la pantalla «Tipos de cambio»
 * (web y app) y el aviso «Confirma el tipo de cambio de hoy». Compartido por
 * la web y la API.
 */
class ExchangeRates
{
    /** Monedas que suelen valer más que la moneda local: se leen «1 USD = X Bs». */
    protected const STRONG = ['USD', 'EUR', 'USDT', 'GBP'];

    /**
     * Una tarjeta por moneda adicional: el de hoy, el sugerido (último anterior),
     * el sentido en que se lee y el historial de los últimos días.
     */
    public function board(int $companyId, int $days = 30): array
    {
        $setting = CompanySetting::current($companyId);
        $base = strtoupper((string) $setting->currency);
        $today = today();

        $cards = [];
        foreach ($setting->extraCurrencies() as $code) {
            $current = ExchangeRate::forDay($companyId, $code, $today);
            $suggested = ExchangeRate::suggestion($companyId, $code, $today);
            $direction = ($current ?? $suggested)?->display($base)['quoted_as'] ?? $this->defaultDirection($code, $base);

            $history = ExchangeRate::withoutGlobalScopes()->where('company_id', $companyId)->where('currency', $code)
                ->whereDate('rate_date', '>=', $today->copy()->subDays($days)->toDateString())
                ->orderByDesc('rate_date')->get();

            $cards[] = [
                'currency'   => $code,
                'name'       => CompanySetting::currencyName($code),
                'symbol'     => $setting->symbolFor($code),
                'quoted_as'  => $direction,
                // «1 [from] = X [to]» en el sentido elegido.
                'from'       => $direction === 'base' ? $base : $code,
                'to'         => $direction === 'base' ? $code : $base,
                'today'      => $current ? $this->row($current, $direction, $setting) : null,
                'suggestion' => $suggested ? $this->row($suggested, $direction, $setting) : null,
                'history'    => $history->values()->map(function (ExchangeRate $r, int $i) use ($history, $direction, $setting) {
                    $previous = $history[$i + 1] ?? null;
                    $row = $this->row($r, $direction, $setting);
                    $prev = $previous ? $this->valueIn($previous, $direction) : null;
                    $row['change'] = $prev ? round(($row['value'] - $prev) * 100 / $prev, 2) : null;

                    return $row;
                })->all(),
            ];
        }

        return [
            'base'     => $base,
            'base_name' => CompanySetting::currencyName($base),
            'date'     => $today->toDateString(),
            'cards'    => $cards,
            'missing'  => $this->missing($companyId),
        ];
    }

    /** Monedas adicionales sin tipo de cambio de hoy (para el aviso del día). */
    public function missing(int $companyId): array
    {
        $setting = CompanySetting::current($companyId);

        return array_values(array_filter($setting->extraCurrencies(), fn ($code) => !ExchangeRate::forDay($companyId, $code)));
    }

    /** Valor para cargar hoy: [currency, value, quoted_as] validado. */
    public function save(int $companyId, string $currency, float $value, string $quotedAs, ?int $userId = null): ExchangeRate
    {
        $setting = CompanySetting::current($companyId);
        $currency = strtoupper($currency);
        if (!in_array($currency, $setting->extraCurrencies(), true)) {
            throw new \DomainException('El salón no cobra en ' . $currency . '.');
        }

        return ExchangeRate::setFor($companyId, $currency, $value, $quotedAs, today(), $userId);
    }

    /** Una fila, leída en el sentido de la tarjeta ($direction 'foreign' o 'base'). */
    protected function row(ExchangeRate $r, string $direction, CompanySetting $setting): array
    {
        $base = strtoupper((string) $setting->currency);
        $value = $this->valueIn($r, $direction);
        [$from, $to] = $direction === 'base' ? [$base, $r->currency] : [$r->currency, $base];

        return [
            'date'       => $r->rate_date->toDateString(),
            'date_label' => $r->rate_date->isToday() ? 'Hoy' : ($r->rate_date->isYesterday() ? 'Ayer' : $r->rate_date->format('d/m/Y')),
            'value'      => $value,
            'quoted_as'  => $direction,
            'rate'       => $r->rate,
            'label'      => '1 ' . $from . ' = ' . ExchangeRate::formatValue($value) . ' ' . $setting->symbolFor($to),
        ];
    }

    /** Valor en ese sentido: 'foreign' = base por 1 moneda; 'base' = moneda por 1 base. Usa lo cargado, sin redondeos. */
    protected function valueIn(ExchangeRate $r, string $direction): float
    {
        if ($r->quoted_value) {
            if ($r->quoted_as === $direction) {
                return (float) $r->quoted_value;
            }

            return round(1 / $r->quoted_value, 8);
        }

        return $direction === 'foreign' ? (float) $r->rate : round(1 / $r->rate, 8);
    }

    protected function defaultDirection(string $code, string $base): string
    {
        if (in_array($code, self::STRONG, true) && !in_array($base, self::STRONG, true)) {
            return 'foreign';
        }
        if (in_array($base, self::STRONG, true) && !in_array($code, self::STRONG, true)) {
            return 'base';
        }

        return 'foreign';
    }
}
