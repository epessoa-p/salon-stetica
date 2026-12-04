<?php

namespace App\Support;

use App\Models\CompanySetting;
use App\Models\ExchangeRate;
use App\Models\PaymentMethod;
use DomainException;

/**
 * Moneda real del dinero que entra o sale con una forma de pago de otra
 * moneda (multimoneda). El monto se registra en la base y, aparte, en la
 * moneda de la forma con el tipo de cambio de HOY.
 */
class Fx
{
    /**
     * fx_currency, fx_rate y fx_amount de $base (en la moneda base) para una
     * forma de pago. Vacío si la forma es de la moneda base.
     *
     * @throws DomainException si falta el tipo de cambio de hoy
     */
    public static function forMethod(int $companyId, ?string $method, float $base): array
    {
        $currency = PaymentMethod::currencyOf($companyId, $method);
        if (!$currency) {
            return [];
        }
        $rate = ExchangeRate::forDay($companyId, $currency);
        if (!$rate) {
            throw new DomainException('Falta el tipo de cambio de hoy de ' . $currency . ': cárgalo en Tipos de cambio para usar esa forma de pago.');
        }

        return ['fx_currency' => $currency, 'fx_rate' => $rate->rate, 'fx_amount' => $rate->fromBase($base)];
    }

    /**
     * Para los formularios: cada forma con su moneda y el cambio de hoy, para
     * mostrar «recibes Bs. 730,00». [code => [name, currency, symbol, quoted_as, quoted_value, label]].
     */
    public static function methodsWithRates(int $companyId): array
    {
        $setting = CompanySetting::current($companyId);
        $accepted = $setting->acceptedCurrencies();

        return collect(PaymentMethod::optionsWithCurrency($companyId))
            ->filter(fn ($m) => !$m['currency'] || isset($accepted[$m['currency']]))
            ->map(function ($m, $code) use ($companyId, $setting) {
                $rate = $m['currency'] ? ExchangeRate::forDay($companyId, $m['currency']) : null;

                return [
                    'code'         => $code,
                    'name'         => $m['name'],
                    'currency'     => $m['currency'],
                    'symbol'       => $m['currency'] ? $setting->symbolFor($m['currency']) : $setting->currency_symbol,
                    'quoted_as'    => $rate?->quoted_as,
                    'quoted_value' => $rate ? (float) $rate->quoted_value : null,
                    'label'        => $rate?->label($setting),
                ];
            })->all();
    }
}
