@extends('layouts.app')

@section('title', 'Datos de prueba')

@php
    $kinds = \App\Services\DemoData\Generator::KINDS;
    $old = old('kinds');
    $labels = ['services' => 'Servicios', 'products' => 'Productos', 'personals' => 'Personal', 'clients' => 'Clientes', 'suppliers' => 'Proveedores', 'cajas' => 'Cajas'];
@endphp

@section('page')
<div class="container-fluid" style="max-width: 1150px;">
    <div class="mb-3">
        <h1 class="mb-1"><i class="bi bi-database-add"></i> Datos de prueba</h1>
        <p class="text-muted mb-0">
            Genera ventas, citas, compras, gastos y clientes en una <strong>empresa de demostración</strong>, con la lógica real del sistema
            (stock, comisiones, caja, puntos). Cada generación es un lote que después puedes borrar sin tocar nada más.
        </p>
    </div>

    @if($errors->any())
        <div class="alert alert-danger" data-test="demo-errors"><ul class="mb-0 ps-3">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
    @endif

    <div class="row g-3">
        {{-- Empresas demo --}}
        <div class="col-lg-4">
            <div class="card border-0 shadow-sm mb-3">
                <div class="card-body">
                    <h6 class="fw-bold mb-2"><i class="bi bi-building-gear text-primary"></i> Empresas demo</h6>
                    @forelse($demos as $d)
                        <div class="d-flex align-items-center justify-content-between gap-2 py-1 {{ $company?->id === $d->id ? 'fw-semibold' : '' }}">
                            <a href="{{ route('demo-data.index', ['company' => $d->id]) }}" class="text-decoration-none {{ $company?->id === $d->id ? '' : 'text-body' }}" data-test="demo-company-{{ $d->id }}">
                                <i class="bi {{ $company?->id === $d->id ? 'bi-record-circle-fill' : 'bi-circle' }} small"></i> {{ $d->name }}
                            </a>
                            <form method="POST" action="{{ route('demo-data.mark') }}" onsubmit="return confirm('¿Quitar «{{ $d->name }}» de las empresas demo? Sus lotes se conservan.')">
                                @csrf
                                <input type="hidden" name="company_id" value="{{ $d->id }}">
                                <input type="hidden" name="is_demo" value="0">
                                <button class="btn btn-sm btn-link text-muted p-0" title="Quitar de demo"><i class="bi bi-x-circle"></i></button>
                            </form>
                        </div>
                    @empty
                        <p class="small text-muted mb-0">Todavía no hay empresas demo. Marca una abajo.</p>
                    @endforelse
                </div>
            </div>

            <div class="card border-0 shadow-sm">
                <div class="card-body">
                    <h6 class="fw-bold mb-2"><i class="bi bi-plus-circle text-primary"></i> Marcar empresa como demo</h6>
                    <div class="alert alert-warning small py-2 mb-2">
                        <i class="bi bi-exclamation-triangle"></i> Nunca marques un salón real: los datos de prueba se mezclarían con sus ventas, caja y reportes.
                    </div>
                    <form method="POST" action="{{ route('demo-data.mark') }}" data-test="mark-form">
                        @csrf
                        <input type="hidden" name="is_demo" value="1">
                        <label class="form-label small mb-1">Empresa</label>
                        <select name="company_id" class="form-select form-select-sm mb-2" required data-search>
                            <option value="">Elegir…</option>
                            @foreach($others as $o)
                                <option value="{{ $o->id }}">{{ $o->name }}</option>
                            @endforeach
                        </select>
                        <label class="form-label small mb-1">Escribe su nombre para confirmar</label>
                        <input type="text" name="confirm" class="form-control form-control-sm mb-2" autocomplete="off" required>
                        <button class="btn btn-sm btn-outline-primary w-100"><i class="bi bi-check2-circle"></i> Marcar como demo</button>
                    </form>
                </div>
            </div>
        </div>

        {{-- Generar --}}
        <div class="col-lg-8">
            @if(!$company)
                <div class="card border-0 shadow-sm"><div class="card-body text-center text-muted py-5">
                    <i class="bi bi-database-x fs-1 d-block mb-2"></i>
                    Marca una empresa como demo para poder generar datos.
                </div></div>
            @else
                <div class="card border-0 shadow-sm mb-3">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-2">
                            <h6 class="fw-bold mb-0"><i class="bi bi-magic text-primary"></i> Generar en <span data-test="demo-selected">{{ $company->name }}</span></h6>
                            <div class="d-flex flex-wrap gap-1 small" data-test="readiness">
                                @foreach($readiness['counts'] as $key => $n)
                                    <span class="badge {{ $n ? 'text-bg-light border' : 'text-bg-warning' }} fw-normal">{{ $labels[$key] }}: {{ $n }}</span>
                                @endforeach
                            </div>
                        </div>

                        <form method="POST" action="{{ route('demo-data.generate') }}" id="demo-form" data-test="generate-form">
                            @csrf
                            <input type="hidden" name="company_id" value="{{ $company->id }}">
                            <div class="row g-2 mb-3">
                                <div class="col-sm-4">
                                    <label class="form-label small mb-1">Desde</label>
                                    <input type="date" name="date_from" class="form-control no-uppercase" value="{{ old('date_from', today()->subDays(30)->toDateString()) }}" required>
                                </div>
                                <div class="col-sm-4">
                                    <label class="form-label small mb-1">Hasta</label>
                                    <input type="date" name="date_to" class="form-control no-uppercase" value="{{ old('date_to', today()->toDateString()) }}" required>
                                </div>
                                <div class="col-sm-4 d-flex align-items-end gap-1">
                                    <button type="button" class="btn btn-sm btn-light border" data-range="7">7 días</button>
                                    <button type="button" class="btn btn-sm btn-light border" data-range="30">30 días</button>
                                    <button type="button" class="btn btn-sm btn-light border" data-range="90">3 meses</button>
                                </div>
                            </div>

                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <span class="small text-muted">Qué generar y cuántos en total en el rango</span>
                                <span class="small">
                                    <a href="#" data-all="1">Todo</a> · <a href="#" data-all="0">Nada</a>
                                </span>
                            </div>
                            <div class="list-group mb-3">
                                @foreach($kinds as $key => [$label, $icon, $default, $max, $help])
                                    @php $checked = $old ? in_array($key, $old, true) : $key !== 'catalog' || !$readiness['counts']['services']; @endphp
                                    <label class="list-group-item d-flex gap-3 align-items-start" data-test="kind-{{ $key }}">
                                        <input class="form-check-input mt-1 flex-shrink-0" type="checkbox" name="kinds[]" value="{{ $key }}" @checked($checked)>
                                        <span class="flex-grow-1">
                                            <span class="fw-semibold"><i class="bi {{ $icon }} text-primary"></i> {{ $label }}</span>
                                            <span class="d-block small text-muted">{{ $help }}</span>
                                            @if(!empty($readiness['warnings'][$key]))
                                                <span class="d-block small text-warning-emphasis"><i class="bi bi-exclamation-triangle"></i> {{ $readiness['warnings'][$key] }}</span>
                                            @endif
                                        </span>
                                        @if($max > 1)
                                            <input type="number" name="qty[{{ $key }}]" min="1" max="{{ $max }}" value="{{ old('qty.' . $key, $default) }}"
                                                   class="form-control form-control-sm no-uppercase flex-shrink-0" style="width: 90px" title="Máximo {{ $max }}">
                                        @endif
                                    </label>
                                @endforeach
                            </div>

                            <div class="small text-muted mb-3">
                                <i class="bi bi-info-circle"></i> Ventas, compras y gastos solo hasta hoy; las citas pueden ser futuras.
                                Cada día con movimientos abre y cierra su turno de caja (el de hoy queda abierto). El profesional de cada línea se elige al azar.
                            </div>
                            <button class="btn btn-primary" type="submit" id="demo-submit" data-test="generate-btn">
                                <i class="bi bi-magic"></i> Generar datos
                            </button>
                        </form>
                    </div>
                </div>

                {{-- Lotes --}}
                <div class="card border-0 shadow-sm">
                    <div class="card-body p-0">
                        <div class="p-3 pb-2"><h6 class="fw-bold mb-0"><i class="bi bi-stack text-primary"></i> Lotes generados</h6></div>
                        <div class="table-responsive">
                            <table class="table align-middle mb-0">
                                <thead class="table-light">
                                    <tr><th class="ps-3">Lote</th><th>Rango</th><th>Qué se generó</th><th class="text-end pe-3"></th></tr>
                                </thead>
                                <tbody>
                                    @forelse($batches as $b)
                                        @php $skipped = $b->summary['skipped'] ?? []; @endphp
                                        <tr data-test="batch-{{ $b->id }}" class="{{ session('demo_batch') === $b->id ? 'table-success' : '' }}">
                                            <td class="ps-3 small">
                                                <span class="fw-semibold">#{{ $b->id }}</span>
                                                <div class="text-muted">{{ $b->created_at->format('d/m/Y H:i') }}@if($b->creator) · {{ $b->creator->name }}@endif</div>
                                            </td>
                                            <td class="small text-nowrap">{{ $b->date_from->format('d/m/Y') }} → {{ $b->date_to->format('d/m/Y') }}</td>
                                            <td class="small">
                                                {{ \App\Http\Controllers\System\DemoDataController::describe($b->summary['created'] ?? []) }}
                                                <span class="text-muted">· {{ $b->records_count }} registros</span>
                                                @if($skipped)
                                                    <details class="mt-1">
                                                        <summary class="text-warning-emphasis">Omitidos: {{ collect($skipped)->flatten()->sum() }}</summary>
                                                        <ul class="mb-0 ps-3 text-muted">
                                                            @foreach($skipped as $kind => $reasons)
                                                                @foreach($reasons as $reason => $n)
                                                                    <li>{{ $kinds[$kind][0] ?? $kind }}: {{ $n }} — {{ $reason }}</li>
                                                                @endforeach
                                                            @endforeach
                                                        </ul>
                                                    </details>
                                                @endif
                                            </td>
                                            <td class="text-end pe-3">
                                                <form method="POST" action="{{ route('demo-data.destroy', $b) }}"
                                                      onsubmit="return confirm('¿Borrar el lote #{{ $b->id }}? Se quitan sus {{ $b->records_count }} registros y se restaura el stock. No se puede deshacer.')">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button class="btn btn-sm btn-outline-danger" data-test="erase-{{ $b->id }}"><i class="bi bi-trash"></i> Borrar</button>
                                                </form>
                                            </td>
                                        </tr>
                                    @empty
                                        <tr><td colspan="4" class="text-center text-muted py-4">Todavía no se generaron lotes en esta empresa.</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            @endif
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
(function () {
    var form = document.getElementById('demo-form');
    if (!form) return;
    var iso = function (d) { return d.toISOString().slice(0, 10); };
    form.querySelectorAll('[data-range]').forEach(function (b) {
        b.addEventListener('click', function () {
            var to = new Date(), from = new Date();
            from.setDate(to.getDate() - (+b.dataset.range));
            form.date_from.value = iso(from);
            form.date_to.value = iso(to);
        });
    });
    form.parentElement.querySelectorAll('[data-all]').forEach(function (a) {
        a.addEventListener('click', function (e) {
            e.preventDefault();
            form.querySelectorAll('input[name="kinds[]"]').forEach(function (c) { c.checked = a.dataset.all === '1'; });
        });
    });
    // Puede tardar: se bloquea el botón para no generar dos veces.
    form.addEventListener('submit', function () {
        var b = document.getElementById('demo-submit');
        b.disabled = true;
        b.innerHTML = '<span class="spinner-border spinner-border-sm"></span> Generando… puede tardar un momento';
    });
})();
</script>
@endpush
