@extends('layouts.app')

@section('title', 'Novedades de Glamora')

@section('page')
@php
    $months = [1 => 'Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio', 'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre'];
@endphp
<div class="container-fluid" style="max-width: 860px;">
    <div class="d-flex justify-content-between align-items-start mb-3 flex-wrap gap-2">
        <div>
            <h1 class="mb-1"><i class="bi bi-stars" style="color:#A85585"></i> Novedades de Glamora</h1>
            <p class="text-muted mb-0">Las mejoras y correcciones del sistema, de la más reciente a la más antigua.</p>
        </div>
        @if(auth()->user()->is_super_admin)
            <a href="{{ route('system-updates.index') }}" class="btn btn-outline-primary"><i class="bi bi-pencil-square"></i> Administrar novedades</a>
        @endif
    </div>

    <div class="d-flex gap-2 flex-wrap mb-4">
        <a href="{{ route('updates.history') }}" class="btn btn-sm {{ $kind ? 'btn-outline-primary' : 'btn-primary' }}">Todas <span class="opacity-75">· {{ $total }}</span></a>
        @foreach(\App\Models\SystemUpdate::KINDS as $key => [$label, $icon])
            @if($counts[$key] ?? 0)
                <a href="{{ route('updates.history', ['kind' => $key]) }}" class="btn btn-sm {{ $kind === $key ? 'btn-primary' : 'btn-outline-primary' }}">
                    <i class="bi {{ $icon }}"></i> {{ $label }} <span class="opacity-75">· {{ $counts[$key] }}</span>
                </a>
            @endif
        @endforeach
    </div>

    @forelse($groups as $ym => $items)
        @php [$y, $m] = explode('-', $ym); @endphp
        <h6 class="text-uppercase text-muted fw-bold small mb-2 mt-4">{{ $months[(int) $m] }} {{ $y }}</h6>
        @foreach($items as $u)
            @php $isNew = in_array($u->id, $unreadIds, true); @endphp
            <div class="card mb-3 update-card {{ $isNew ? 'is-new' : '' }}" id="novedad-{{ $u->id }}" data-test="update-card">
                <div class="card-body">
                    <div class="d-flex align-items-center gap-2 mb-2 flex-wrap">
                        <span class="badge {{ $u->kindBadge() }}"><i class="bi {{ $u->kindIcon() }}"></i> {{ $u->kindLabel() }}</span>
                        <span class="small text-muted">{{ $u->published_at->format('d/m/Y') }}</span>
                        @if($isNew)<span class="badge rounded-pill text-bg-danger">Sin leer</span>@endif
                    </div>
                    <h5 class="fw-bold mb-2">{{ $u->title }}</h5>
                    <div class="update-body">{{ $u->bodyHtml() }}</div>
                    @if($u->linkUrl())
                        <a href="{{ $u->linkUrl() }}" class="btn btn-sm btn-outline-primary mt-1">Ver más <i class="bi bi-arrow-right"></i></a>
                    @endif
                </div>
            </div>
        @endforeach
    @empty
        <div class="card"><div class="card-body text-center text-muted py-5">
            <i class="bi bi-stars fs-2 d-block mb-2"></i>Todavía no hay novedades{{ $kind ? ' de este tipo' : '' }}.
        </div></div>
    @endforelse
</div>

@push('styles')
<style>
    .update-card.is-new { border-left: 4px solid var(--accent) !important; }
    .update-body { color: #374151; font-size: .93rem; }
    .update-body p { margin-bottom: .5rem; }
    .update-body ul { padding-left: 1.2rem; margin-bottom: .5rem; }
    .update-body li { margin-bottom: .15rem; }
    .update-card:target { box-shadow: 0 0 0 .2rem rgba(var(--accent-rgb), .25) !important; }
</style>
@endpush
@endsection
