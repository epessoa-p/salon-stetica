@extends('layouts.app')

@section('title', 'Monedas')

@section('page')
<div class="container-fluid" style="max-width: 1150px;">
    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
        <div>
            <h1 class="mb-1"><i class="bi bi-cash-stack"></i> Monedas</h1>
            <p class="text-muted mb-0">
                El catálogo de la plataforma. Cada salón usa solo las que le actives en <strong>Editar empresa</strong>
                (su moneda base y las que acepta); agregar una moneda aquí no la activa en ningún salón.
            </p>
        </div>
        <a href="{{ route('currencies.create') }}" class="btn btn-primary"><i class="bi bi-plus-circle"></i> Nueva moneda</a>
    </div>

    <div class="card border-0 shadow-sm">
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th class="ps-3">Moneda</th>
                        <th>Símbolo</th>
                        <th>Tipo</th>
                        <th>Billetes y monedas</th>
                        <th>En uso</th>
                        <th class="text-center">Estado</th>
                        <th class="text-end pe-3"></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($currencies as $c)
                        @php $u = $usage[$c->code]; @endphp
                        <tr class="{{ $c->active ? '' : 'opacity-50' }}">
                            <td class="ps-3">
                                <span class="fw-bold">{{ $c->code }}</span>
                                <div class="small text-muted">{{ $c->name }}</div>
                            </td>
                            <td>{{ $c->symbol }}</td>
                            <td>
                                @if($c->can_be_base)
                                    <span class="badge bg-primary-subtle text-primary-emphasis">Base o cobro</span>
                                @else
                                    <span class="badge bg-warning-subtle text-warning-emphasis">Solo cobro</span>
                                @endif
                            </td>
                            <td class="small text-muted" style="max-width: 280px;">
                                @if($c->denominations())
                                    {{ implode(' · ', array_map(fn ($v) => rtrim(rtrim(number_format($v, 2, ',', '.'), '0'), ','), array_merge($c->denominations()['billete'], $c->denominations()['moneda']))) }}
                                @else
                                    —
                                @endif
                            </td>
                            <td class="small">
                                @if(array_sum($u))
                                    {{ \App\Http\Controllers\System\CurrencyController::usageText($u) }}
                                @else
                                    <span class="text-muted">Sin uso</span>
                                @endif
                            </td>
                            <td class="text-center"><span class="badge {{ $c->active ? 'bg-success' : 'bg-secondary' }}">{{ $c->active ? 'Activa' : 'Inactiva' }}</span></td>
                            <td class="text-end pe-3">
                                <a href="{{ route('currencies.edit', $c) }}" class="btn btn-sm btn-outline-primary"><i class="bi bi-pencil"></i></a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="text-center text-muted py-5">El catálogo está vacío: ejecuta el script de monedas.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
    <p class="small text-muted mt-3"><i class="bi bi-info-circle"></i>
        <strong>Base o cobro:</strong> puede ser la moneda base de un salón (necesita sus billetes y monedas para el cierre de caja) o una moneda adicional.
        <strong>Solo cobro:</strong> solo como moneda adicional, por ejemplo una criptomoneda.
    </p>
</div>
@endsection
