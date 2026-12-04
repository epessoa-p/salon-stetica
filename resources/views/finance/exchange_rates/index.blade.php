@extends('layouts.app')

@section('title', 'Tipos de cambio')

@section('page')
<div class="container-fluid" style="max-width: 1100px;">
    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
        <div>
            <h1 class="mb-1"><i class="bi bi-currency-exchange"></i> Tipos de cambio</h1>
            <p class="text-muted mb-0">
                Cárgalos cada día antes de cobrar. Cada cobro queda con el cambio de ese momento: si mañana cambia, lo ya cobrado y las comisiones no se mueven.
            </p>
        </div>
    </div>

    @if($errors->any())
        <div class="alert alert-danger"><ul class="mb-0 ps-3">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
    @endif

    @if(!$board)
        <div class="alert alert-info">Selecciona una empresa para ver sus tipos de cambio.</div>
    @elseif(empty($board['cards']))
        <div class="alert alert-info d-flex gap-2"><i class="bi bi-info-circle-fill"></i>
            Este salón cobra solo en {{ $board['base_name'] }}. Las monedas adicionales las activa el administrador de la plataforma.</div>
    @else
        <p class="small text-muted mb-3"><i class="bi bi-info-circle"></i> Moneda base: <strong>{{ $board['base'] }} — {{ $board['base_name'] }}</strong>. Los precios, reportes y comisiones se calculan en ella.</p>

        <div class="row g-4">
            @foreach($board['cards'] as $card)
                @php
                    $current = $card['today'];
                    $suggestion = $card['suggestion'];
                    $value = old('currency') === $card['currency'] ? old('value') : ($current['value'] ?? $suggestion['value'] ?? '');
                    $uid = 'er-' . strtolower($card['currency']);
                @endphp
                <div class="col-lg-6">
                    <div class="card border-0 shadow-sm h-100">
                        <div class="card-body p-4">
                            <div class="d-flex justify-content-between align-items-start gap-2 mb-3">
                                <div>
                                    <h5 class="fw-bold mb-0">{{ $card['currency'] }}</h5>
                                    <div class="small text-muted">{{ $card['name'] }}</div>
                                </div>
                                @if($current)
                                    <span class="badge rounded-pill text-bg-success"><i class="bi bi-check2-circle"></i> Hoy: {{ $current['label'] }}</span>
                                @else
                                    <span class="badge rounded-pill text-bg-warning"><i class="bi bi-exclamation-triangle"></i> Falta el de hoy</span>
                                @endif
                            </div>

                            <form method="POST" action="{{ route('exchange-rates.store') }}" class="er-form" id="{{ $uid }}">
                                @csrf
                                <input type="hidden" name="currency" value="{{ $card['currency'] }}">
                                <input type="hidden" name="quoted_as" value="{{ $card['quoted_as'] }}" data-dir>
                                <div class="d-flex align-items-center gap-2 flex-wrap">
                                    <span class="fs-5 fw-semibold" data-from>1 {{ $card['from'] }}</span>
                                    <span class="fs-5">=</span>
                                    <div class="input-group" style="max-width: 230px;">
                                        <input type="number" name="value" step="any" min="0" class="form-control form-control-lg no-uppercase" required
                                               value="{{ $value }}" placeholder="0,00" data-value>
                                        <span class="input-group-text" data-to>{{ $card['to'] }}</span>
                                    </div>
                                    <button type="button" class="btn btn-sm btn-light border" data-swap title="Invertir: escribirlo al revés">
                                        <i class="bi bi-arrow-left-right"></i>
                                    </button>
                                </div>
                                <div class="d-flex gap-2 mt-3 flex-wrap">
                                    <button class="btn btn-primary"><i class="bi bi-check-lg"></i> {{ $current ? 'Corregir el de hoy' : 'Guardar el de hoy' }}</button>
                                    @if(!$current && $suggestion)
                                        <button type="button" class="btn btn-outline-primary" data-use-suggestion data-suggested="{{ $suggestion['value'] }}" data-dir-of="{{ $card['quoted_as'] }}">
                                            Usar el de {{ mb_strtolower($suggestion['date_label']) }} ({{ \App\Models\ExchangeRate::formatValue($suggestion['value']) }})
                                        </button>
                                    @endif
                                </div>
                                <small class="text-muted d-block mt-2">
                                    @if($suggestion)
                                        Último anterior: {{ $suggestion['label'] }} ({{ mb_strtolower($suggestion['date_label']) }}).
                                    @else
                                        Es el primero: después se te sugerirá el del día anterior.
                                    @endif
                                </small>
                            </form>

                            @if(count($card['history']))
                                <div class="table-responsive mt-3">
                                    <table class="table table-sm align-middle mb-0 small">
                                        <thead class="table-light"><tr><th>Fecha</th><th class="text-end">Tipo de cambio</th><th class="text-end">Variación</th></tr></thead>
                                        <tbody>
                                            @foreach(array_slice($card['history'], 0, 10) as $h)
                                                <tr>
                                                    <td>{{ $h['date_label'] }}</td>
                                                    <td class="text-end">{{ $h['label'] }}</td>
                                                    <td class="text-end">
                                                        @if($h['change'] === null)<span class="text-muted">—</span>
                                                        @elseif($h['change'] == 0)<span class="text-muted">0 %</span>
                                                        @else<span class="{{ $h['change'] > 0 ? 'text-danger' : 'text-success' }}">{{ $h['change'] > 0 ? '+' : '' }}{{ number_format($h['change'], 2, ',', '.') }} %</span>@endif
                                                    </td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                            @endif
                        </div>
                    </div>
                </div>
            @endforeach
        </div>
    @endif
</div>

@push('scripts')
<script>
document.querySelectorAll('.er-form').forEach(function (form) {
    var dir = form.querySelector('[data-dir]'), value = form.querySelector('[data-value]');
    var from = form.querySelector('[data-from]'), to = form.querySelector('[data-to]');
    // Invertir el sentido: «1 USD = 36,5 Bs» ↔ «1 Bs = 0,0274 USD», convirtiendo el número escrito.
    form.querySelector('[data-swap]').addEventListener('click', function () {
        var a = from.textContent.replace('1 ', ''), b = to.textContent;
        from.textContent = '1 ' + b; to.textContent = a;
        dir.value = dir.value === 'foreign' ? 'base' : 'foreign';
        var n = parseFloat(value.value);
        if (n > 0) value.value = +(1 / n).toFixed(8);
    });
    var use = form.querySelector('[data-use-suggestion]');
    if (use) use.addEventListener('click', function () {
        var s = parseFloat(use.getAttribute('data-suggested'));
        value.value = dir.value === use.getAttribute('data-dir-of') ? s : +(1 / s).toFixed(8);
        form.submit();
    });
});
</script>
@endpush
@endsection
