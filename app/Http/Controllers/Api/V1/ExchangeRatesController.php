<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\CompanySetting;
use App\Services\ExchangeRates;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Tipos de cambio del día desde la app (salones que cobran en varias monedas). */
class ExchangeRatesController extends ApiController
{
    public function index(ExchangeRates $rates): JsonResponse
    {
        // Lo ve quien los carga o quien cobra (para saber a cuánto está).
        if (!$this->can('exchange_rates.edit') && !$this->can('sales.create')) {
            return $this->forbidden();
        }

        return response()->json($rates->board($this->company()->id) + ['can_edit' => $this->can('exchange_rates.edit')]);
    }

    public function store(Request $request, ExchangeRates $rates): JsonResponse
    {
        if (!$this->can('exchange_rates.edit')) {
            return $this->forbidden();
        }

        $data = $request->validate([
            'currency'  => ['required', 'string', 'max:10'],
            'value'     => ['required', 'numeric', 'gt:0', 'max:999999999'],
            'quoted_as' => ['required', 'in:foreign,base'],
        ], [
            'value.required' => 'Escribe el tipo de cambio.',
            'value.gt'       => 'El tipo de cambio debe ser mayor que cero.',
            'value.numeric'  => 'El tipo de cambio debe ser un número.',
        ]);

        $companyId = $this->company()->id;
        try {
            $rate = $rates->save($companyId, $data['currency'], (float) $data['value'], $data['quoted_as'], auth()->id());
        } catch (\DomainException $e) {
            return $this->fail(422, 'invalid_currency', $e->getMessage());
        }

        return response()->json([
            'message' => 'Tipo de cambio de hoy guardado: ' . $rate->label(CompanySetting::current($companyId)) . '.',
        ] + $rates->board($companyId) + ['can_edit' => true]);
    }
}
