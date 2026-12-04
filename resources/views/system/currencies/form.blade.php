@extends('layouts.app')

@section('title', $currency->exists ? 'Editar moneda' : 'Nueva moneda')

@section('page')
@php
    $denominations = $currency->denominations() ?? ['billete' => [], 'moneda' => []];
    $join = fn (array $values) => implode(', ', array_map(fn ($v) => rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.'), $values));
    $inUse = $usage && array_sum($usage) > 0;
@endphp
<div class="container-fluid" style="max-width: 820px;">
    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
        <div>
            <h1 class="mb-1">{{ $currency->exists ? 'Editar moneda ' . $currency->code : 'Nueva moneda' }}</h1>
            <p class="text-muted mb-0">Agregarla al catálogo no la activa en ningún salón: se activa en Editar empresa.</p>
        </div>
        <a href="{{ route('currencies.index') }}" class="btn btn-outline-secondary"><i class="bi bi-arrow-left"></i> Volver</a>
    </div>

    @if($errors->any())
        <div class="alert alert-danger"><ul class="mb-0 ps-3">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
    @endif

    @if($inUse)
        <div class="alert alert-light border small"><i class="bi bi-info-circle"></i>
            En uso: {{ \App\Http\Controllers\System\CurrencyController::usageText($usage) }}. Por eso no se puede desactivar.
        </div>
    @endif

    <form method="POST" action="{{ $currency->exists ? route('currencies.update', $currency) : route('currencies.store') }}" class="card border-0 shadow-sm">
        @csrf
        @if($currency->exists) @method('PUT') @endif
        <div class="card-body p-4">
            <div class="row g-3">
                <div class="col-md-3">
                    <label class="form-label" for="code">Código <span class="text-danger">*</span></label>
                    <input type="text" id="code" name="code" class="form-control no-uppercase text-uppercase" maxlength="10" required
                           value="{{ old('code', $currency->code) }}" placeholder="BRL" @disabled($currency->exists)>
                    <small class="text-muted">{{ $currency->exists ? 'No cambia: lo usan salones y movimientos.' : 'ISO de 3 letras o el de la cripto (USDC).' }}</small>
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="name">Nombre <span class="text-danger">*</span></label>
                    <input type="text" id="name" name="name" class="form-control no-uppercase" maxlength="80" required
                           value="{{ old('name', $currency->name) }}" placeholder="Real brasileño">
                </div>
                <div class="col-md-3">
                    <label class="form-label" for="symbol">Símbolo <span class="text-danger">*</span></label>
                    <input type="text" id="symbol" name="symbol" class="form-control no-uppercase" maxlength="10" required
                           value="{{ old('symbol', $currency->symbol) }}" placeholder="R$">
                </div>

                <div class="col-12">
                    <div class="form-check form-switch">
                        <input type="hidden" name="can_be_base" value="0">
                        <input class="form-check-input" type="checkbox" name="can_be_base" value="1" id="can_be_base"
                               @checked(old('can_be_base', $currency->can_be_base))>
                        <label class="form-check-label" for="can_be_base">Puede ser la moneda base de un salón</label>
                    </div>
                    <small class="text-muted">Desactívalo para monedas solo de cobro, como una criptomoneda: se aceptan, pero no tienen billetes para el cierre de caja.</small>
                </div>

                <div class="col-12" id="denominations">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label" for="bills">Billetes</label>
                            <input type="text" id="bills" name="bills" class="form-control no-uppercase" maxlength="300"
                                   value="{{ old('bills', $join($denominations['billete'])) }}" placeholder="200, 100, 50, 20, 10">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="coins">Monedas</label>
                            <input type="text" id="coins" name="coins" class="form-control no-uppercase" maxlength="300"
                                   value="{{ old('coins', $join($denominations['moneda'])) }}" placeholder="5, 2, 1, 0.5">
                        </div>
                    </div>
                    <small class="text-muted">Separados por coma; los decimales con punto. Es la lista sugerida para el cierre de caja de los salones con esta moneda base (cada salón la puede ajustar).</small>
                </div>

                <div class="col-md-3">
                    <label class="form-label" for="sort_order">Orden</label>
                    <input type="number" id="sort_order" name="sort_order" class="form-control no-uppercase" min="0" max="9999"
                           value="{{ old('sort_order', $currency->sort_order) }}">
                </div>
                <div class="col-md-9 d-flex align-items-end">
                    <div class="form-check form-switch">
                        <input type="hidden" name="active" value="0">
                        <input class="form-check-input" type="checkbox" name="active" value="1" id="active"
                               @checked(old('active', $currency->active)) @disabled($inUse)>
                        @if($inUse)<input type="hidden" name="active" value="1">@endif
                        <label class="form-check-label" for="active">Activa (se puede elegir en Editar empresa)</label>
                    </div>
                </div>
            </div>
        </div>
        <div class="card-footer bg-white border-0 px-4 pb-4 d-flex gap-2">
            <button class="btn btn-primary"><i class="bi bi-check-lg"></i> {{ $currency->exists ? 'Guardar cambios' : 'Agregar moneda' }}</button>
            <a href="{{ route('currencies.index') }}" class="btn btn-light border">Cancelar</a>
        </div>
    </form>
</div>

@push('scripts')
<script>
(function () {
    var base = document.getElementById('can_be_base'), box = document.getElementById('denominations');
    function sync() { box.hidden = !base.checked; }
    base.addEventListener('change', sync); sync();
})();
</script>
@endpush
@endsection
