<?php

namespace App\Http\Controllers\System;

use App\Http\Controllers\Controller;
use App\Models\CompanySetting;
use App\Models\Currency;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Plataforma › Monedas (solo super admin): el catálogo del que cada salón
 * elige su moneda base y las que acepta. Una moneda en uso no se puede
 * desactivar, y si es base de algún salón sigue pudiendo ser base.
 */
class CurrencyController extends Controller
{
    public function index()
    {
        $currencies = Currency::query()->orderBy('sort_order')->orderBy('code')->get();

        return view('system.currencies.index', [
            'currencies' => $currencies,
            'usage'      => $currencies->mapWithKeys(fn (Currency $c) => [$c->code => $c->usage()]),
        ]);
    }

    public function create()
    {
        return view('system.currencies.form', [
            'currency' => new Currency(['can_be_base' => true, 'active' => true, 'sort_order' => ((int) Currency::max('sort_order')) + 10]),
            'usage'    => null,
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        Currency::create($data);

        return redirect()->route('currencies.index')->with('success', 'Moneda ' . $data['code'] . ' agregada. Ya se puede elegir en Editar empresa.');
    }

    public function edit(Currency $currency)
    {
        return view('system.currencies.form', ['currency' => $currency, 'usage' => $currency->usage()]);
    }

    public function update(Request $request, Currency $currency)
    {
        $data = $this->validated($request, $currency);
        $usage = $currency->usage();

        if (!$data['active'] && array_sum($usage) > 0) {
            throw ValidationException::withMessages(['active' => 'No se puede desactivar ' . $currency->code . ': ' . $this->usageText($usage) . '.']);
        }
        if (!$data['can_be_base'] && $usage['base'] > 0) {
            throw ValidationException::withMessages(['can_be_base' => $currency->code . ' es la moneda base de ' . $usage['base'] . ' ' . ($usage['base'] === 1 ? 'salón' : 'salones') . ': debe seguir pudiendo ser base.']);
        }

        unset($data['code']); // el código no cambia
        $currency->update($data);

        return redirect()->route('currencies.index')->with('success', 'Moneda ' . $currency->code . ' actualizada.');
    }

    /** «la usan 3 salones como base, 1 salón la acepta, 2 formas de pago» */
    public static function usageText(array $usage): string
    {
        $parts = [];
        if ($usage['base']) $parts[] = $usage['base'] . ' ' . ($usage['base'] === 1 ? 'salón la tiene' : 'salones la tienen') . ' como moneda base';
        if ($usage['extra']) $parts[] = $usage['extra'] . ' ' . ($usage['extra'] === 1 ? 'salón la acepta' : 'salones la aceptan');
        if ($usage['methods']) $parts[] = $usage['methods'] . ' ' . ($usage['methods'] === 1 ? 'forma de pago' : 'formas de pago');
        if ($usage['accounts']) $parts[] = $usage['accounts'] . ' ' . ($usage['accounts'] === 1 ? 'cuenta' : 'cuentas');

        return implode(', ', $parts);
    }

    protected function validated(Request $request, ?Currency $currency = null): array
    {
        $request->merge(['code' => strtoupper(trim((string) ($currency?->code ?? $request->input('code'))))]);

        $data = $request->validate([
            'code'       => ['required', 'regex:/^[A-Z0-9]{2,10}$/', Rule::unique('currencies', 'code')->ignore($currency?->id)],
            'name'       => ['required', 'string', 'max:80'],
            'symbol'     => ['required', 'string', 'max:10'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'bills'      => ['nullable', 'string', 'max:300'],
            'coins'      => ['nullable', 'string', 'max:300'],
        ], [
            'code.required'   => 'Escribe el código de la moneda (por ejemplo, BRL).',
            'code.regex'      => 'El código va en mayúsculas, de 2 a 10 letras o números (por ejemplo, BRL o USDC).',
            'code.unique'     => 'Ya existe una moneda con ese código.',
            'name.required'   => 'Escribe el nombre de la moneda.',
            'symbol.required' => 'Escribe el símbolo con que se muestran los montos (por ejemplo, R$).',
        ]);

        $canBeBase = $request->boolean('can_be_base');
        // Si puede ser base, necesita sus billetes y monedas para el cierre de caja.
        $denominations = ['billete' => [], 'moneda' => []];
        if ($canBeBase) {
            $denominations = CompanySetting::parseDenominations($data['bills'] ?? '', $data['coins'] ?? '');
        } elseif (trim(($data['bills'] ?? '') . ($data['coins'] ?? '')) !== '') {
            $denominations = CompanySetting::parseDenominations($data['bills'] ?? '', $data['coins'] ?? '');
        }

        return [
            'code'        => $data['code'],
            'name'        => trim($data['name']),
            'symbol'      => trim($data['symbol']),
            'can_be_base' => $canBeBase,
            'bills'       => $denominations['billete'] ?: null,
            'coins'       => $denominations['moneda'] ?: null,
            'active'      => $request->boolean('active'),
            'sort_order'  => (int) ($data['sort_order'] ?? 0),
        ];
    }
}
