{{-- Contenido del desplegable de la campanita (se carga al abrirla). --}}
@php
    $levelColor = ['danger' => '#dc3545', 'warning' => '#d97706', 'info' => '#2563eb'];
    $latest = $updates->take(5);
    // Si no hay avisos pero sí novedades sin leer, se abre directo en Novedades.
    $startTab = (!count($alerts) && $unread) ? 'updates' : 'alerts';
@endphp
<div class="notif-panel" data-unread="{{ $unread }}" data-start="{{ $startTab }}">
    <div class="notif-head">
        <span class="fw-semibold">Notificaciones</span>
        <div class="notif-tabs" role="tablist">
            <button type="button" class="notif-tab" data-tab="alerts" role="tab">
                Avisos @if(count($alerts))<span class="notif-pill">{{ count($alerts) }}</span>@endif
            </button>
            <button type="button" class="notif-tab" data-tab="updates" role="tab">
                Novedades @if($unread)<span class="notif-pill notif-pill-new" data-test="unread-pill">{{ $unread }}</span>@endif
            </button>
        </div>
    </div>

    <div class="notif-pane" data-pane="alerts">
        @forelse($alerts as $a)
            <a class="notif-item" href="{{ $a['url'] ?? '#' }}" data-test="alert-{{ $a['key'] }}">
                <span class="notif-icon" style="--lvl: {{ $levelColor[$a['level']] ?? '#6b7280' }}"><i class="bi {{ $a['icon'] }}"></i></span>
                <span class="min-w-0">
                    <span class="notif-title">{{ $a['title'] }}</span>
                    @if($a['detail'])<span class="notif-detail">{{ $a['detail'] }}</span>@endif
                </span>
                <i class="bi bi-chevron-right notif-go"></i>
            </a>
        @empty
            <div class="notif-empty">
                <i class="bi bi-check2-circle"></i>
                <div class="fw-semibold">Todo en orden</div>
                <div class="small text-muted">No hay nada pendiente por ahora.</div>
            </div>
        @endforelse
        @if($company && $user->hasPermissionInCompany('settings.edit', $company))
            <a class="notif-foot" href="{{ route('settings.edit') }}#notif-card"><i class="bi bi-sliders"></i> Elegir qué avisos recibe el salón</a>
        @endif
    </div>

    <div class="notif-pane" data-pane="updates" hidden>
        @forelse($latest as $u)
            @php $isNew = $u->isUnreadFor($user); @endphp
            <a class="notif-item {{ $isNew ? 'is-new' : '' }}" href="{{ route('updates.history') }}#novedad-{{ $u->id }}" data-test="update-{{ $u->id }}">
                <span class="notif-icon" style="--lvl: #A85585"><i class="bi {{ $u->kindIcon() }}"></i></span>
                <span class="min-w-0">
                    <span class="notif-title">{{ $u->title }}</span>
                    <span class="notif-detail">
                        <span class="badge {{ $u->kindBadge() }} me-1">{{ $u->kindLabel() }}</span>{{ $u->published_at->format('d/m/Y') }}
                    </span>
                </span>
                @if($isNew)<span class="notif-dot" title="Sin leer"></span>@endif
            </a>
        @empty
            <div class="notif-empty">
                <i class="bi bi-stars"></i>
                <div class="small text-muted">Todavía no hay novedades.</div>
            </div>
        @endforelse
        <a class="notif-foot" href="{{ route('updates.history') }}" data-test="history-link"><i class="bi bi-clock-history"></i> Ver historial de novedades</a>
    </div>
</div>
