<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Services\ExchangeRates;
use Illuminate\Http\Request;

/**
 * Tipos de cambio del día (multimoneda). Se cargan a mano cada día, con el
 * del día anterior como sugerencia. Exige el permiso exchange_rates.edit.
 */
class ExchangeRateController extends Controller
{
    public function __construct(protected ExchangeRates $rates)
    {
    }

    public function index()
    {
        $company = auth()->user()->getCurrentCompany();
        if (!$company) {
            return view('finance.exchange_rates.index', ['board' => null]);
        }

        return view('finance.exchange_rates.index', ['board' => $this->rates->board($company->id)]);
    }

    public function store(Request $request)
    {
        $company = auth()->user()->getCurrentCompany() ?? abort(404);
        $data = $request->validate([
            'currency'  => ['required', 'string', 'max:10'],
            'value'     => ['required', 'numeric', 'gt:0', 'max:999999999'],
            'quoted_as' => ['required', 'in:foreign,base'],
        ], [
            'value.required' => 'Escribe el tipo de cambio.',
            'value.gt'       => 'El tipo de cambio debe ser mayor que cero.',
            'value.numeric'  => 'El tipo de cambio debe ser un número.',
        ]);

        try {
            $rate = $this->rates->save($company->id, $data['currency'], (float) $data['value'], $data['quoted_as'], auth()->id());
        } catch (\DomainException $e) {
            return $request->wantsJson()
                ? response()->json(['message' => $e->getMessage()], 422)
                : back()->withErrors(['currency' => $e->getMessage()]);
        }

        $message = 'Tipo de cambio de hoy guardado: ' . $rate->label(\App\Models\CompanySetting::current($company->id)) . '.';

        return $request->wantsJson()
            ? response()->json(['message' => $message, 'rate' => $rate->rate])
            : redirect()->route('exchange-rates.index')->with('success', $message);
    }
}
