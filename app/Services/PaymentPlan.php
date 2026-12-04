<?php

namespace App\Services;

use App\Models\CompanySetting;
use App\Models\ExchangeRate;
use App\Models\PaymentMethod;

/**
 * Cómo se paga lo que se cobra en una venta (multimoneda, etapa 2).
 *
 * Entrada (la del POS y la app):
 *   payments: [{method: código, amount: monto EN LA MONEDA de esa forma}, …]
 *   change_method: forma de efectivo en que se entrega el vuelto (opcional)
 * Sin `payments`, `payment_method` es un pago único por todo (como siempre).
 *
 * Reglas:
 *  - Cada pago se convierte a la moneda base con el tipo de cambio de HOY.
 *    Sin él, el cobro no sigue: se pide cargarlo (missing_rates).
 *  - Al convertir, la diferencia de centavos la absorbe el último pago en
 *    otra moneda, para que cuadre exacto con lo que se cobra.
 *  - Se puede pagar de más solo con efectivo: el exceso es el vuelto, que
 *    sale del último pago en efectivo y se entrega en la forma elegida
 *    (por ejemplo, pagó en dólares y recibe el vuelto en bolívares).
 */
class PaymentPlan
{
    /** Formas activas: [código => [name, currency, cash, icon]]. Las de una moneda que el salón ya no acepta no aparecen. */
    public function methods(int $companyId): array
    {
        $accepted = CompanySetting::current($companyId)->acceptedCurrencies();
        $rows = PaymentMethod::withoutGlobalScopes()->where('company_id', $companyId)->where('active', true)
            ->orderBy('sort_order')->orderBy('name')->get(['code', 'name', 'currency', 'affects_cash', 'icon']);

        if ($rows->isEmpty()) {
            return collect(PaymentMethod::FALLBACK)->map(fn ($m) => ['name' => $m[0], 'currency' => null, 'cash' => (bool) $m[2], 'icon' => $m[1]])->all();
        }

        return $rows->filter(fn ($m) => !$m->currency || isset($accepted[$m->currency]))
            ->mapWithKeys(fn ($m) => [$m->code => [
                'name'     => $m->name,
                'currency' => $m->currency ?: null,
                'cash'     => (bool) $m->affects_cash,
                'icon'     => $m->icon ?: 'bi-credit-card-2-front',
            ]])->all();
    }

    /**
     * Arma y valida los pagos de lo que se cobra ahora ($charge, en la base).
     * No agrega errores si todavía no se eligió ninguna forma (cotización).
     */
    public function build(int $companyId, array $data, float $charge): array
    {
        $setting = CompanySetting::current($companyId);
        $methods = $this->methods($companyId);
        $charge = round(max(0, $charge), 2);
        $errors = [];
        $missingRates = [];
        $rates = [];
        $rate = function (string $currency) use (&$rates, &$missingRates, $companyId) {
            if (!array_key_exists($currency, $rates)) {
                $rates[$currency] = ExchangeRate::forDay($companyId, $currency);
            }
            if (!$rates[$currency]) {
                $missingRates[] = $currency;
            }

            return $rates[$currency];
        };

        $raw = $data['payments'] ?? null;
        $explicit = is_array($raw) && count($raw) > 0;
        if (!$explicit) {
            $code = $data['payment_method'] ?? null;
            $raw = $code ? [['method' => $code, 'amount' => null]] : [];
        }

        $lines = [];
        if ($charge > 0) {
            foreach (array_values($raw) as $index => $p) {
                $code = (string) ($p['method'] ?? '');
                $method = $methods[$code] ?? null;
                if (!$method) {
                    $errors[] = 'La forma de pago «' . PaymentMethod::label($code, $companyId) . '» no está disponible.';
                    continue;
                }
                $currency = $method['currency'];
                $fx = $currency ? $rate($currency) : null;
                if ($currency && !$fx) {
                    continue;
                }

                $amount = $p['amount'] ?? null;
                if ($amount === null || $amount === '') {
                    // Sin monto: lo que falta, en la moneda de esa forma.
                    $left = max(0, round($charge - array_sum(array_column($lines, 'base')), 2));
                    $amount = $fx ? $fx->fromBase($left) : $left;
                }
                $amount = round((float) $amount, 2);
                if ($amount <= 0) {
                    continue;
                }

                $lines[] = [
                    'index'      => $index,                          // posición en lo que se envió
                    'method'     => $code,
                    'name'       => $method['name'],
                    'cash'       => $method['cash'],
                    'currency'   => $currency,
                    'symbol'     => $currency ? $setting->symbolFor($currency) : $setting->currency_symbol,
                    'amount'     => $amount,                          // en su moneda (lo entregado)
                    'base'       => $fx ? $fx->toBase($amount) : $amount, // lo entregado, en la base
                    'rate'       => $fx ? (float) $fx->rate : null,
                    'rate_label' => $fx ? $fx->label($setting) : null,
                ];
            }
        }

        // Centavos de la conversión: los absorbe el último pago en otra moneda.
        $fxIndexes = array_keys(array_filter($lines, fn ($l) => $l['currency'] !== null));
        $paid = round(array_sum(array_column($lines, 'base')), 2);
        $diff = round($charge - $paid, 2);
        if ($diff != 0.0 && $fxIndexes && abs($diff) <= 0.01 * count($fxIndexes) + 0.0001) {
            $last = end($fxIndexes);
            $lines[$last]['base'] = round($lines[$last]['base'] + $diff, 2);
            $paid = $charge;
        }

        // Lo aplicado a la venta: todo, salvo el vuelto (sale del último pago en efectivo).
        foreach ($lines as $i => $l) {
            $lines[$i]['applied'] = $l['base'];
            $lines[$i]['fx_applied'] = $l['currency'] ? $l['amount'] : null;
        }

        $change = 0.0;
        $changeMethod = null;
        $changeAmount = null;
        $changeCurrency = null;
        $missing = max(0, round($charge - $paid, 2));

        if ($lines && $missing > 0 && !$missingRates) {
            $errors[] = 'Falta cobrar ' . $setting->money($missing) . '.';
        } elseif (!$lines && $charge > 0 && $explicit && !$missingRates) {
            $errors[] = 'Indica cuánto se paga.';
        }

        if ($paid > $charge + 0.004) {
            $change = round($paid - $charge, 2);
            $cashIndexes = array_keys(array_filter($lines, fn ($l) => $l['cash']));
            $donor = $cashIndexes ? end($cashIndexes) : null;

            if ($donor === null) {
                $errors[] = 'Lo pagado supera lo que se cobra en ' . $setting->money($change) . ': solo un pago en efectivo puede dar vuelto.';
            } elseif ($lines[$donor]['base'] + 0.004 < $change) {
                $errors[] = 'El vuelto (' . $setting->money($change) . ') no puede superar lo pagado en efectivo.';
            } else {
                $requested = (string) ($data['change_method'] ?? '');
                $changeMethod = isset($methods[$requested]) && $methods[$requested]['cash'] ? $requested : $lines[$donor]['method'];
                $changeCurrency = $methods[$changeMethod]['currency'];
                $changeFx = $changeCurrency ? $rate($changeCurrency) : null;
                $changeAmount = $changeCurrency ? ($changeFx ? $changeFx->fromBase($change) : null) : $change;

                $d = $lines[$donor];
                $applied = round($d['base'] - $change, 2);
                $lines[$donor]['applied'] = $applied;
                if ($d['currency']) {
                    // Vuelto en la misma forma: se resta exacto en su moneda; en otra, en proporción.
                    $lines[$donor]['fx_applied'] = $changeMethod === $d['method'] && $changeAmount !== null
                        ? round($d['amount'] - $changeAmount, 2)
                        : ($d['base'] > 0 ? round($d['amount'] * $applied / $d['base'], 2) : 0.0);
                }
            }
        }

        $missingRates = array_values(array_unique($missingRates));
        if ($missingRates) {
            $errors[] = 'Falta el tipo de cambio de hoy de ' . implode(', ', $missingRates) . '. Confírmalo para cobrar en esa moneda.';
        }

        return [
            'lines'           => $lines,
            'charge'          => $charge,
            'paid'            => $paid,
            'missing'         => $missing,
            'change'          => $change,
            'change_method'   => $changeMethod,
            'change_currency' => $changeCurrency,
            'change_amount'   => $changeAmount,
            'change_symbol'   => $changeCurrency ? $setting->symbolFor($changeCurrency) : $setting->currency_symbol,
            'main_method'     => count($lines) > 1 ? 'mixto' : ($lines[0]['method'] ?? ($data['payment_method'] ?? PaymentMethod::defaultCodeFor($companyId))),
            'missing_rates'   => $missingRates,
            // Para confirmar el de hoy en el mismo cobro: sentido de lectura y el de ayer sugerido.
            'rate_cards'      => $missingRates ? $this->rateCards($companyId, $missingRates) : [],
            'equivalents'     => $this->equivalents($setting, $companyId, $charge),
            'errors'          => array_values(array_unique($errors)),
        ];
    }

    /** Tarjetas para cargar el cambio de hoy de las monedas que faltan. */
    protected function rateCards(int $companyId, array $currencies): array
    {
        return collect(app(ExchangeRates::class)->board($companyId)['cards'])
            ->whereIn('currency', $currencies)
            ->map(fn ($c) => [
                'currency'   => $c['currency'],
                'quoted_as'  => $c['quoted_as'],
                'from'       => $c['from'],
                'to'         => $c['to'],
                'suggestion' => $c['suggestion']['value'] ?? null,
            ])->values()->all();
    }

    /** Lo que se cobra en cada moneda adicional con el cambio de hoy: «≈ Bs 730,00». */
    public function equivalents(CompanySetting $setting, int $companyId, float $charge): array
    {
        $out = [];
        foreach ($setting->extraCurrencies() as $currency) {
            $fx = ExchangeRate::forDay($companyId, $currency);
            $out[] = [
                'currency'   => $currency,
                'symbol'     => $setting->symbolFor($currency),
                'amount'     => $fx ? $fx->fromBase($charge) : null,
                'rate_label' => $fx ? $fx->label($setting) : null,
            ];
        }

        return $out;
    }

    /**
     * Reparte la propina entre los pagos en proporción a lo aplicado (el último
     * absorbe el redondeo). Devuelve la propina de cada pago, en la base.
     */
    public static function splitTip(array $lines, float $tip): array
    {
        $tip = round($tip, 2);
        $total = array_sum(array_column($lines, 'applied'));
        $out = [];
        $left = $tip;
        $last = count($lines) - 1;
        foreach (array_values($lines) as $i => $l) {
            $part = $i === $last ? $left : ($total > 0 ? round($tip * $l['applied'] / $total, 2) : 0.0);
            $part = max(0, min($part, (float) $l['applied']));
            $out[] = $part;
            $left = round($left - $part, 2);
        }

        return $out;
    }
}
