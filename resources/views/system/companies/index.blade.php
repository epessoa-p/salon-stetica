@extends('layouts.app')

@section('title', 'Empresas')

@section('page')
@php
    $CA = \App\Services\CompanyActivity::class;
    $levels = $CA::LEVELS;
    $subStatus = $CA::SUB_STATUS;
    $countries = \App\Models\CompanySetting::COUNTRIES;
    // Enlace que conserva los filtros y cambia solo uno.
    $link = fn (array $change) => route('companies.index', array_filter(array_merge($filters, $change, ['page' => null]), fn ($v) => $v !== null && $v !== ''));
@endphp
<div class="container-fluid">
    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
        <div>
            <h1 class="mb-1"><i class="bi bi-building"></i> Empresas</h1>
            <p class="text-muted mb-0">{{ $total }} {{ $total === 1 ? 'salón' : 'salones' }}. Actividad = último uso del sistema o último registro (venta, cita, cliente…).</p>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            @include('system.companies.partials.requirements')
            <a href="{{ route('companies.create') }}" class="btn btn-primary">
                <i class="bi bi-plus-circle"></i> Nueva Empresa
            </a>
        </div>
    </div>

    {{-- Filtros rápidos --}}
    <div class="d-flex gap-2 flex-wrap mb-3">
        @foreach($levels as $key => [$label, $color])
            @php $n = $counts['levels'][$key] ?? 0; $on = $filters['actividad'] === $key; @endphp
            <a href="{{ $link(['actividad' => $on ? null : $key]) }}" class="activity-chip {{ $on ? 'is-on' : '' }}" data-test="chip-{{ $key }}">
                <span class="activity-dot" style="background: {{ $color }}"></span> {{ $label }} <strong>{{ $n }}</strong>
            </a>
        @endforeach
        @php $on = $filters['estado'] === 'por_vencer'; @endphp
        <a href="{{ $link(['estado' => $on ? null : 'por_vencer']) }}" class="activity-chip {{ $on ? 'is-on' : '' }}">
            <i class="bi bi-hourglass-split text-warning"></i> Vencen en 7 días <strong>{{ $counts['expiring'] }}</strong>
        </a>
        @php $on = $filters['estado'] === 'vencidas'; @endphp
        <a href="{{ $link(['estado' => $on ? null : 'vencidas']) }}" class="activity-chip {{ $on ? 'is-on' : '' }}">
            <i class="bi bi-exclamation-octagon text-danger"></i> Vencidas o en gracia <strong>{{ $counts['expired'] }}</strong>
        </a>
    </div>

    <div class="card">
        <div class="card-body pb-0">
            <form method="GET" class="row g-2 align-items-end mb-3">
                <div class="col-md-4">
                    <input type="search" name="q" value="{{ $filters['q'] }}" class="form-control no-uppercase" placeholder="Buscar por nombre, correo, NIT o teléfono">
                </div>
                <div class="col-6 col-md-2">
                    <select name="estado" class="form-select" onchange="this.form.submit()" aria-label="Suscripción">
                        <option value="">Toda suscripción</option>
                        @foreach(['trial', 'active', 'grace', 'expired', 'none'] as $key)
                            <option value="{{ $key }}" @selected($filters['estado'] === $key)>{{ $subStatus[$key][0] }}</option>
                        @endforeach
                        <option value="por_vencer" @selected($filters['estado'] === 'por_vencer')>Vencen en 7 días</option>
                        <option value="vencidas" @selected($filters['estado'] === 'vencidas')>Vencidas o en gracia</option>
                    </select>
                </div>
                <div class="col-6 col-md-2">
                    <select name="actividad" class="form-select" onchange="this.form.submit()" aria-label="Actividad">
                        <option value="">Toda actividad</option>
                        @foreach($levels as $key => [$label])
                            <option value="{{ $key }}" @selected($filters['actividad'] === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-6 col-md-2">
                    <select name="orden" class="form-select" onchange="this.form.submit()" aria-label="Orden">
                        <option value="nombre" @selected($filters['orden'] === 'nombre')>Por nombre</option>
                        <option value="actividad" @selected($filters['orden'] === 'actividad')>Actividad reciente</option>
                        <option value="vence" @selected($filters['orden'] === 'vence')>Vence primero</option>
                        <option value="alta" @selected($filters['orden'] === 'alta')>Más nuevas</option>
                    </select>
                </div>
                <div class="col-6 col-md-2 d-flex gap-2">
                    <button class="btn btn-primary flex-grow-1"><i class="bi bi-search"></i> Buscar</button>
                    @if(array_filter([$filters['q'], $filters['estado'], $filters['actividad']]))
                        <a href="{{ route('companies.index') }}" class="btn btn-light border" title="Quitar filtros"><i class="bi bi-x-lg"></i></a>
                    @endif
                </div>
            </form>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead>
                    <tr>
                        <th class="ps-3">Empresa</th>
                        <th class="text-nowrap">Creada</th>
                        <th>Suscripción</th>
                        <th>Actividad</th>
                        <th class="text-center">Usuarios</th>
                        <th class="text-end pe-3">Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($companies as $company)
                        @php
                            $i = $info[$company->id];
                            [$levelLabel, $levelColor] = $levels[$i['level']];
                            [$subLabel, $subClass] = $subStatus[$i['status']] ?? $subStatus['none'];
                            $country = $countries[$i['country']][0] ?? null;
                        @endphp
                        <tr data-test="company-{{ $company->id }}">
                            <td class="ps-3">
                                <a href="{{ route('companies.show', $company) }}" class="fw-bold text-decoration-none text-body">{{ $company->name }}</a>
                                @unless($company->active)<span class="badge bg-danger ms-1">Inactiva</span>@endunless
                                <div class="small text-muted">
                                    {{ collect([$country, $i['currency']])->filter()->implode(' · ') }}
                                </div>
                            </td>
                            <td class="text-nowrap" data-test="created-{{ $company->id }}">
                                @if($company->created_at)
                                    <div class="small fw-semibold">{{ $company->created_at->format('d/m/Y') }}</div>
                                    <div class="small text-muted">{{ $company->created_at->locale('es')->diffForHumans() }}</div>
                                @else <span class="text-muted">—</span> @endif
                            </td>
                            <td>
                                <div class="small fw-semibold">{{ $i['subscription']?->plan?->name ?? 'Sin plan' }}</div>
                                <span class="badge {{ $subClass }}">{{ $subLabel }}</span>
                                @if($i['days_left'] !== null)
                                    <span class="small {{ $i['days_left'] < 0 ? 'text-danger' : ($i['days_left'] <= 7 ? 'text-warning-emphasis fw-semibold' : 'text-muted') }}">
                                        {{ $i['days_left'] < 0 ? 'venció hace ' . abs($i['days_left']) . ' d' : ($i['days_left'] === 0 ? 'vence hoy' : 'vence en ' . $i['days_left'] . ' d') }}
                                    </span>
                                @endif
                            </td>
                            <td>
                                <div class="d-flex align-items-center gap-2">
                                    <span class="activity-dot" style="background: {{ $levelColor }}" title="{{ $levelLabel }}"></span>
                                    <span class="fw-semibold">{{ $i['last_activity'] ? $CA::ago($i['last_activity']) : 'Sin uso' }}</span>
                                </div>
                                <div class="small text-muted">
                                    @if($i['last_seen_at'])
                                        <i class="bi {{ $i['last_seen_via'] === 'app' ? 'bi-phone' : 'bi-laptop' }}"></i> {{ $i['last_seen_by'] }} · {{ $CA::ago($i['last_seen_at']) }}
                                    @elseif($i['last_record_at'])
                                        Último registro: {{ $i['last_record'] }} · {{ $i['last_record_at']->format('d/m/Y') }}
                                    @else
                                        Nadie entró todavía
                                    @endif
                                </div>
                            </td>
                            <td class="text-center">
                                <span class="fw-semibold">{{ $i['users'] }}</span><span class="text-muted">{{ $i['users_limit'] !== null ? ' / ' . $i['users_limit'] : '' }}</span>
                            </td>
                            <td class="text-end pe-3 text-nowrap">
                                <a href="{{ route('companies.show', $company) }}" class="btn btn-sm btn-outline-primary" title="Ver detalle"><i class="bi bi-eye"></i></a>
                                <a href="{{ route('companies.edit', $company) }}" class="btn btn-sm btn-outline-secondary" title="Editar"><i class="bi bi-pencil"></i></a>
                                <form action="{{ route('companies.destroy', $company) }}" method="POST" class="d-inline">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-sm btn-outline-danger" title="Eliminar" onclick="return confirm(@js('¿Eliminar la empresa ' . $company->name . '? Sus usuarios ya no podrán entrar.'))">
                                        <i class="bi bi-trash"></i>
                                    </button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-center text-muted py-5">Ninguna empresa coincide con los filtros.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
    <div class="mt-3">{{ $companies->links() }}</div>
</div>

@push('styles')
<style>
    .activity-dot { display: inline-block; width: 10px; height: 10px; border-radius: 50%; flex: 0 0 10px; }
    .activity-chip {
        display: inline-flex; align-items: center; gap: .4rem; padding: .3rem .75rem; border-radius: 20px;
        border: 1px solid var(--app-border); background: #fff; color: #374151; text-decoration: none; font-size: .85rem;
    }
    .activity-chip:hover { border-color: var(--accent-soft-2); color: #111827; }
    .activity-chip.is-on { border-color: var(--accent); background: var(--accent-soft); color: var(--accent-dark); }
</style>
@endpush
@endsection
