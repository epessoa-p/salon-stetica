@extends('layouts.base')

@section('content')
@php
    $currentCompany = auth()->user()->getCurrentCompany();
    $activeCompanies = auth()->user()->activeCompanies()->get();

    // Colores base de la empresa activa (con fallback al tema por defecto).
    $headerBg = $currentCompany?->primary_color ?: \App\Models\Company::DEFAULT_PRIMARY_COLOR;
    $navBg    = $currentCompany?->secondary_color ?: \App\Models\Company::DEFAULT_SECONDARY_COLOR;

    // Texto legible según luminancia del fondo.
    $contrastText = function (string $hex): string {
        $hex = ltrim($hex, '#');
        if (strlen($hex) === 3) {
            $hex = $hex[0].$hex[0].$hex[1].$hex[1].$hex[2].$hex[2];
        }
        if (strlen($hex) !== 6) {
            return '#ffffff';
        }
        $r = hexdec(substr($hex, 0, 2));
        $g = hexdec(substr($hex, 2, 2));
        $b = hexdec(substr($hex, 4, 2));
        $luminance = (0.299 * $r + 0.587 * $g + 0.114 * $b) / 255;
        return $luminance > 0.6 ? '#1b1b1b' : '#ffffff';
    };

    $headerText = $contrastText($headerBg);
    $navText    = $contrastText($navBg);

    // Aclara (%>0) u oscurece (%<0) un color para generar degradados.
    $shade = function (string $hex, int $percent): string {
        $hex = ltrim($hex, '#');
        if (strlen($hex) === 3) {
            $hex = $hex[0].$hex[0].$hex[1].$hex[1].$hex[2].$hex[2];
        }
        if (strlen($hex) !== 6) {
            return '#'.$hex;
        }
        $ch = function (int $c) use ($percent): int {
            $v = $percent >= 0 ? $c + (255 - $c) * ($percent / 100) : $c * (1 + $percent / 100);
            return (int) max(0, min(255, round($v)));
        };
        return sprintf('#%02x%02x%02x', $ch(hexdec(substr($hex, 0, 2))), $ch(hexdec(substr($hex, 2, 2))), $ch(hexdec(substr($hex, 4, 2))));
    };

    $headerGradA = $shade($headerBg, 14);
    $headerGradB = $shade($headerBg, -16);
    $navGradA    = $shade($navBg, 7);
    $navGradB    = $shade($navBg, -5);

    // Acento del tema (botones, enlaces, foco): el color de la cabecera.
    $rgb = function (string $hex): string {
        $hex = ltrim($hex, '#');
        if (strlen($hex) === 3) {
            $hex = $hex[0].$hex[0].$hex[1].$hex[1].$hex[2].$hex[2];
        }
        return strlen($hex) === 6
            ? hexdec(substr($hex, 0, 2)).', '.hexdec(substr($hex, 2, 2)).', '.hexdec(substr($hex, 4, 2))
            : '168, 85, 133';
    };
    // Con una cabecera clara los botones no se leerían: se usa el mismo tono
    // (HSL) con la luminosidad y saturación de un botón legible.
    $readable = function (string $hex) use ($contrastText): string {
        if ($contrastText($hex) === '#ffffff') {
            return $hex;
        }
        $hex = ltrim($hex, '#');
        if (strlen($hex) === 3) {
            $hex = $hex[0].$hex[0].$hex[1].$hex[1].$hex[2].$hex[2];
        }
        if (strlen($hex) !== 6) {
            return \App\Models\Company::DEFAULT_PRIMARY_COLOR;
        }
        [$r, $g, $b] = [hexdec(substr($hex, 0, 2)) / 255, hexdec(substr($hex, 2, 2)) / 255, hexdec(substr($hex, 4, 2)) / 255];
        $max = max($r, $g, $b);
        $min = min($r, $g, $b);
        $d = $max - $min;
        // Gris o casi gris: no hay tono que conservar.
        if ($d < 0.04) {
            return \App\Models\Company::DEFAULT_PRIMARY_COLOR;
        }
        $h = match (true) {
            $max === $r => fmod(($g - $b) / $d + 6, 6),
            $max === $g => ($b - $r) / $d + 2,
            default => ($r - $g) / $d + 4,
        } * 60;
        [$s, $l] = [0.38, 0.47];
        $c = (1 - abs(2 * $l - 1)) * $s;
        $x = $c * (1 - abs(fmod($h / 60, 2) - 1));
        $m = $l - $c / 2;
        [$r, $g, $b] = match (intdiv((int) $h, 60)) {
            0 => [$c, $x, 0], 1 => [$x, $c, 0], 2 => [0, $c, $x],
            3 => [0, $x, $c], 4 => [$x, 0, $c], default => [$c, 0, $x],
        };
        return sprintf('#%02x%02x%02x', round(($r + $m) * 255), round(($g + $m) * 255), round(($b + $m) * 255));
    };
    $accent = $readable($headerBg);
    $accentRgb   = $rgb($accent);
    $accentDark  = $shade($accent, -14);
    $accentSoft  = $shade($accent, 90);
    $accentSoft2 = $shade($accent, 70);
@endphp

<style>
    :root {
        --company-header-bg: {{ $headerBg }};
        --company-header-text: {{ $headerText }};
        --company-header-grad: linear-gradient(120deg, {{ $headerGradA }} 0%, {{ $headerBg }} 45%, {{ $headerGradB }} 100%);
        --company-nav-bg: {{ $navBg }};
        --company-nav-text: {{ $navText }};
        --company-nav-grad: linear-gradient(180deg, {{ $navGradA }} 0%, {{ $navBg }} 55%, {{ $navGradB }} 100%);
        /* Acento: el color de la cabecera se reutiliza en el menú activo */
        --company-accent: {{ $headerBg }};
        --company-accent-text: {{ $headerText }};

        /* Tema Glamora (el mismo de la app): Bootstrap toma el color de la empresa */
        --accent-rgb: {{ $accentRgb }};
        --accent-dark: {{ $accentDark }};
        --accent-soft: {{ $accentSoft }};
        --accent-soft-2: {{ $accentSoft2 }};
        --app-bg: #faf6f8;
        --app-border: #eee2e9;
        --accent: {{ $accent }};
        --bs-primary: {{ $accent }};
        --bs-primary-rgb: {{ $accentRgb }};
        --bs-primary-text-emphasis: {{ $accentDark }};
        --bs-primary-bg-subtle: {{ $accentSoft }};
        --bs-primary-border-subtle: {{ $accentSoft2 }};
        --bs-link-color: {{ $accent }};
        --bs-link-color-rgb: {{ $accentRgb }};
        --bs-link-hover-color: {{ $accentDark }};
        --bs-link-hover-color-rgb: {{ $rgb($accentDark) }};
        --bs-focus-ring-color: rgba({{ $accentRgb }}, .25);
    }
</style>

<div class="app-shell d-flex">
    <aside class="app-sidebar" id="appSidebar">
        <div class="sidebar-brand">
            <button class="btn btn-link p-0 me-2 d-lg-none text-dark" type="button" data-bs-toggle="offcanvas" data-bs-target="#appSidebarMobile" aria-controls="appSidebarMobile">
                <i class="bi bi-list fs-4"></i>
            </button>
            @if($currentCompany)
                @if($currentCompany->logo)
                    <div class="brand-logo"><img src="{{ asset('storage/'.$currentCompany->logo) }}" alt="{{ $currentCompany->name }}"></div>
                @else
                    <div class="brand-icon"><i class="bi bi-shop"></i></div>
                @endif
                <div>
                    <div class="brand-title">{{ $currentCompany->name }}</div>
                </div>
            @else
                <div class="brand-logo brand-logo-iso"><img src="{{ asset('images/brand/glamora-isotipo-sm.png') }}" alt="Glamora" onerror="this.style.display='none'"></div>
                <div>
                    <div class="brand-title">Glamora</div>
                    <small class="text-muted">Modo Global</small>
                </div>
            @endif
        </div>

        @include('layouts.partials.navigation', ['navPrefix' => 'desktop'])
    </aside>

    <main class="app-main">
        <nav class="navbar navbar-expand-lg app-topbar mb-4">
            <div class="container-fluid px-0">
                <div class="d-flex align-items-center gap-3">
                    <button class="btn btn-icon d-lg-none" type="button" data-bs-toggle="offcanvas" data-bs-target="#appSidebarMobile" aria-controls="appSidebarMobile">
                        <i class="bi bi-list"></i>
                    </button>
                    {{-- Escritorio: oculta el menú y deja la barra de íconos (o lo vuelve a mostrar). --}}
                    <button class="btn btn-icon d-none d-lg-grid" type="button" id="navCollapseToggle" data-test="nav-toggle"
                            title="Ocultar menú" aria-label="Ocultar o mostrar el menú" aria-controls="appSidebar">
                        <i class="bi bi-list"></i>
                    </button>
                    @php
                        $authUser = auth()->user();
                        $userCargo = $authUser->is_super_admin
                            ? 'Super Administrador'
                            : ($authUser->personal?->cargo?->name ?? 'Sin cargo');
                    @endphp
                    <span class="topbar-label"><i class="bi bi-person-badge me-1"></i>{{ $userCargo }}</span>
                    {{-- El nombre solo si aporta algo: el super admin se llama igual que su cargo --}}
                    @if($authUser->name !== $userCargo)
                        <span class="topbar-separator">|</span>
                        <span class="text-muted small">{{ $authUser->name }}</span>
                    @endif

                    @if(!auth()->user()->is_super_admin && $activeCompanies->count() > 1)
                        <div class="dropdown">
                            <button class="btn btn-outline-light btn-sm dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                                <i class="bi bi-buildings"></i> Empresa
                            </button>
                            <ul class="dropdown-menu shadow border-0">
                                @foreach($activeCompanies as $company)
                                    <li>
                                        <form action="{{ route('set-company', $company->id) }}" method="POST">
                                            @csrf
                                            <button type="submit" class="dropdown-item d-flex justify-content-between align-items-center">
                                                <span>{{ $company->name }}</span>
                                                @if($currentCompany && $currentCompany->id === $company->id)
                                                    <i class="bi bi-check-lg text-success"></i>
                                                @endif
                                            </button>
                                        </form>
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    @endif
                </div>

                <div class="d-flex align-items-center gap-2">
                    {{-- Marca rápida de asistencia para quien tiene ficha de personal --}}
                    @php
                        $ownPersonal = $currentCompany
                            ? \App\Models\Personal::where('company_id', $currentCompany->id)->where('user_id', auth()->id())->first()
                            : null;
                        $openShift = $ownPersonal
                            ? \App\Models\Attendance::where('personal_id', $ownPersonal->id)->whereNull('check_out')->latest('check_in')->first()
                            : null;
                    @endphp
                    {{-- Acceso a la caja: la sesión que abrió este usuario, o abrir una. --}}
                    @php
                        $canCash = $currentCompany && $currentCompany->planAllows('finance')
                            && ($authUser->is_super_admin || $authUser->hasPermissionInCompany('cash.view', $currentCompany));
                        $myCashSession = $canCash
                            ? \App\Models\CashSession::with('register')->where('status', 'open')->where('opened_by', $authUser->id)
                                ->whereHas('register', fn ($q) => $q->where('company_id', $currentCompany->id))
                                ->latest('opened_at')->first()
                            : null;
                        $canOpenCash = $canCash && ($authUser->is_super_admin || $authUser->hasPermissionInCompany('cash.open', $currentCompany));
                    @endphp
                    @if($myCashSession)
                        <a href="{{ route('cash-sessions.show', $myCashSession) }}" class="btn btn-logout" title="Caja abierta desde las {{ $myCashSession->opened_at?->format('H:i') }}">
                            <i class="bi bi-cash-stack"></i><span class="d-none d-md-inline"> {{ $myCashSession->register?->name ?? 'Mi caja' }}</span>
                            <span class="cash-dot" aria-hidden="true"></span>
                        </a>
                    @elseif($canOpenCash)
                        <a href="{{ route('cash-sessions.create') }}" class="btn btn-logout" title="No tienes una caja abierta">
                            <i class="bi bi-cash-stack"></i><span class="d-none d-md-inline"> Abrir caja</span>
                        </a>
                    @elseif($canCash)
                        <a href="{{ route('cash-sessions.index') }}" class="btn btn-logout">
                            <i class="bi bi-cash-stack"></i><span class="d-none d-md-inline"> Caja</span>
                        </a>
                    @endif
                    @if($ownPersonal)
                        <form action="{{ route('attendance.self') }}" method="POST" class="m-0">
                            @csrf
                            @if($openShift)
                                <button name="action" value="out" class="btn btn-logout" title="En turno desde las {{ $openShift->check_in->format('H:i') }}">
                                    <i class="bi bi-box-arrow-right"></i><span class="d-none d-md-inline"> Marcar salida</span>
                                    <span class="d-none d-lg-inline opacity-75">· {{ $openShift->check_in->format('H:i') }}</span>
                                </button>
                            @else
                                <button name="action" value="in" class="btn btn-logout">
                                    <i class="bi bi-box-arrow-in-right"></i><span class="d-none d-md-inline"> Marcar entrada</span>
                                </button>
                            @endif
                        </form>
                    @endif
                    {{-- Campanita: avisos del salón y novedades de Glamora. El contador se pide
                         después de cargar la página y el panel al abrirla, para no frenar nada. --}}
                    <div class="dropdown" id="notifBell"
                         data-summary="{{ route('notifications.summary') }}" data-panel="{{ route('notifications.panel') }}"
                         data-seen="{{ route('notifications.seen') }}" data-csrf="{{ csrf_token() }}">
                        <button class="btn btn-icon position-relative" type="button" data-bs-toggle="dropdown" data-bs-auto-close="outside"
                                aria-expanded="false" title="Notificaciones" data-test="bell">
                            <i class="bi bi-bell"></i>
                            <span class="notif-badge d-none" data-test="bell-count"></span>
                        </button>
                        <div class="dropdown-menu dropdown-menu-end shadow border-0 notif-menu p-0">
                            <div class="notif-loading"><span class="spinner-border spinner-border-sm"></span> Cargando…</div>
                        </div>
                    </div>
                    {{-- Ayuda: abre el manual en el módulo de la pantalla actual. --}}
                    @php $helpModule = \App\Support\Manual::moduleForRoute(request()->route()?->getName()); @endphp
                    <a href="{{ route('manual.index', $helpModule ? ['m' => $helpModule] : []) }}" class="btn btn-icon" title="Manual de uso" data-test="help-button">
                        <i class="bi bi-question-circle"></i>
                    </a>
                    {{-- Menú del perfil: datos del usuario, accesos propios y cerrar sesión --}}
                    @php
                        $initials = collect(preg_split('/\s+/', trim($authUser->name)))->filter()->take(2)
                            ->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->implode('') ?: '?';
                        $canMyCompany = $currentCompany && ($authUser->is_super_admin || $authUser->hasPermissionInCompany('my-company.view', $currentCompany));
                    @endphp
                    <div class="dropdown">
                        <button class="btn btn-icon" type="button" data-bs-toggle="dropdown" aria-expanded="false" title="Mi perfil">
                            <i class="bi bi-person-circle"></i>
                        </button>
                        <ul class="dropdown-menu dropdown-menu-end shadow border-0 profile-menu">
                            <li class="profile-menu-head">
                                <span class="profile-avatar">{{ $initials }}</span>
                                <div class="min-w-0">
                                    <div class="fw-semibold text-truncate">{{ $authUser->name }}</div>
                                    <div class="small text-secondary text-truncate">{{ $authUser->email }}</div>
                                    <div class="small text-secondary text-truncate">
                                        {{ $userCargo }}@if($currentCompany) · {{ $currentCompany->name }}@endif
                                    </div>
                                </div>
                            </li>
                            @if($ownPersonal || $canMyCompany)
                                <li><hr class="dropdown-divider"></li>
                            @endif
                            @if($ownPersonal)
                                <li><a class="dropdown-item" href="{{ route('attendance.mine') }}"><i class="bi bi-clock-history me-2"></i>Mi asistencia</a></li>
                                @if($currentCompany->planAllows('commissions'))
                                    <li><a class="dropdown-item" href="{{ route('commissions.mine') }}"><i class="bi bi-wallet2 me-2"></i>Mis comisiones</a></li>
                                @endif
                            @endif
                            @if($canMyCompany)
                                <li><a class="dropdown-item" href="{{ route('my-company.edit') }}"><i class="bi bi-building me-2"></i>Mi empresa</a></li>
                            @endif
                            {{-- Visible solo donde se puede instalar (public/js/pwa.js). --}}
                            <li class="d-none" data-pwa-install>
                                <a class="dropdown-item" href="#"><i class="bi bi-phone me-2"></i>Instalar app</a>
                            </li>
                            <li><hr class="dropdown-divider"></li>
                            <li>
                                <form action="{{ route('logout') }}" method="POST" class="m-0">
                                    @csrf
                                    <button class="dropdown-item text-danger" type="submit">
                                        <i class="bi bi-box-arrow-right me-2"></i>Cerrar sesión
                                    </button>
                                </form>
                            </li>
                        </ul>
                    </div>
                </div>
            </div>
        </nav>

        @if(isset($breadcrumbs))
            <nav aria-label="breadcrumb" class="mb-4">
                <ol class="breadcrumb">
                    @foreach($breadcrumbs as $label => $url)
                        @if($loop->last)
                            <li class="breadcrumb-item active">{{ $label }}</li>
                        @else
                            <li class="breadcrumb-item"><a href="{{ $url }}" class="text-decoration-none">{{ $label }}</a></li>
                        @endif
                    @endforeach
                </ol>
            </nav>
        @endif

        @if($message = session('success'))
            <div class="alert alert-success alert-dismissible fade show" role="alert">
                <i class="bi bi-check-circle"></i> {{ $message }}
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        @endif

        @if($message = session('warning'))
            <div class="alert alert-warning alert-dismissible fade show" role="alert">
                <i class="bi bi-exclamation-triangle"></i> {{ $message }}
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        @endif

        @if($message = session('error'))
            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                <i class="bi bi-exclamation-circle"></i> {{ $message }}
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        @endif

        @include('layouts.partials.subscription-banner')

        @yield('page')
    </main>
</div>

<div class="offcanvas offcanvas-start" tabindex="-1" id="appSidebarMobile" aria-labelledby="appSidebarMobileLabel">
    <div class="offcanvas-header">
        <h5 class="offcanvas-title" id="appSidebarMobileLabel">Menu</h5>
        <button type="button" class="btn-close {{ $navText === '#ffffff' ? 'btn-close-white' : '' }}" data-bs-dismiss="offcanvas" aria-label="Close"></button>
    </div>
    <div class="offcanvas-body p-0">
        <nav class="p-3">
            @include('layouts.partials.navigation', ['navPrefix' => 'mobile'])
        </nav>
    </div>
</div>

@push('styles')
<style>
    .app-shell {
        min-height: 100vh;
        background: var(--app-bg);
    }

    /* ── Tema Glamora: tarjetas, botones y formularios como en la app ── */
    .app-main .card {
        border: 1px solid var(--app-border);
        border-radius: 14px;
        box-shadow: 0 1px 3px rgba(var(--accent-rgb), .05);
    }

    .app-main .card > .card-header:first-child {
        border-radius: 13px 13px 0 0;
    }

    /* Las cabeceras con bg-* (bg-white, bg-light…) quedan planas, sin degradado */
    .app-main .card > .card-header[class*="bg-"] {
        background-image: none;
        color: var(--bs-body-color);
    }

    .app-main .card > .card-header:not([class*="bg-"]) {
        background: var(--company-header-grad);
        color: var(--company-header-text);
    }

    .app-main .card > .card-footer:last-child {
        border-radius: 0 0 13px 13px;
    }

    .app-main .card > .table-responsive:last-child,
    .app-main .card > .list-group:last-child {
        border-radius: 0 0 13px 13px;
    }

    .btn {
        border-radius: 10px;
    }

    .btn-sm {
        border-radius: 8px;
    }

    .btn-primary {
        --bs-btn-color: #ffffff;
        --bs-btn-bg: var(--accent);
        --bs-btn-border-color: var(--accent);
        --bs-btn-hover-color: #ffffff;
        --bs-btn-hover-bg: var(--accent-dark);
        --bs-btn-hover-border-color: var(--accent-dark);
        --bs-btn-active-color: #ffffff;
        --bs-btn-active-bg: var(--accent-dark);
        --bs-btn-active-border-color: var(--accent-dark);
        --bs-btn-disabled-color: #ffffff;
        --bs-btn-disabled-bg: var(--accent);
        --bs-btn-disabled-border-color: var(--accent);
        --bs-btn-focus-shadow-rgb: var(--accent-rgb);
        background: var(--bs-btn-bg);
        border: 1px solid var(--bs-btn-border-color);
    }

    .btn-primary:hover {
        transform: none;
        box-shadow: 0 4px 12px rgba(var(--accent-rgb), .3);
    }

    .btn-outline-primary {
        --bs-btn-color: var(--accent);
        --bs-btn-border-color: var(--accent);
        --bs-btn-hover-color: #ffffff;
        --bs-btn-hover-bg: var(--accent);
        --bs-btn-hover-border-color: var(--accent);
        --bs-btn-active-color: #ffffff;
        --bs-btn-active-bg: var(--accent-dark);
        --bs-btn-active-border-color: var(--accent-dark);
        --bs-btn-disabled-color: var(--accent);
        --bs-btn-disabled-border-color: var(--accent);
        --bs-btn-focus-shadow-rgb: var(--accent-rgb);
    }

    .btn-check:checked + .btn-outline-primary {
        color: #ffffff;
        background: var(--accent);
        border-color: var(--accent);
    }

    .app-main .form-control,
    .app-main .form-select {
        border-radius: 10px;
        border-color: #e4d6de;
    }

    .app-main .input-group > .form-control,
    .app-main .input-group > .form-select,
    .app-main .input-group > .btn,
    .app-main .input-group > .input-group-text {
        border-radius: 0;
    }

    .app-main .input-group > :first-child { border-top-left-radius: 10px; border-bottom-left-radius: 10px; }
    .app-main .input-group > :last-child { border-top-right-radius: 10px; border-bottom-right-radius: 10px; }

    .form-control:focus,
    .form-select:focus {
        border-color: var(--accent-soft-2);
        box-shadow: 0 0 0 .2rem rgba(var(--accent-rgb), .18);
    }

    .form-check-input:checked {
        background-color: var(--accent);
        border-color: var(--accent);
    }

    .form-check-input:focus {
        border-color: var(--accent-soft-2);
        box-shadow: 0 0 0 .2rem rgba(var(--accent-rgb), .18);
    }

    .app-main .table thead,
    .app-main .table thead th {
        background-color: var(--accent-soft);
        border-bottom-color: var(--app-border);
        color: #5b4a55;
    }

    .app-main .table tbody tr:hover {
        background-color: #fdf9fb;
    }

    .pagination {
        --bs-pagination-color: var(--accent);
        --bs-pagination-hover-color: var(--accent-dark);
        --bs-pagination-focus-color: var(--accent-dark);
        --bs-pagination-focus-box-shadow: 0 0 0 .2rem rgba(var(--accent-rgb), .18);
        --bs-pagination-active-bg: var(--accent);
        --bs-pagination-active-border-color: var(--accent);
        --bs-pagination-active-color: #ffffff;
    }

    .nav-pills {
        --bs-nav-pills-link-active-bg: var(--accent);
        --bs-nav-pills-link-active-color: #ffffff;
        --bs-nav-pills-border-radius: 10px;
    }

    .nav-link {
        --bs-nav-link-color: var(--accent);
        --bs-nav-link-hover-color: var(--accent-dark);
    }

    .nav-tabs .nav-link.active {
        color: var(--accent-dark);
        font-weight: 600;
    }

    .dropdown-menu {
        --bs-dropdown-link-active-bg: var(--accent);
        --bs-dropdown-link-active-color: #ffffff;
        border-radius: 12px;
    }

    .list-group {
        --bs-list-group-active-bg: var(--accent);
        --bs-list-group-active-border-color: var(--accent);
        --bs-list-group-active-color: #ffffff;
    }

    .progress {
        --bs-progress-bar-bg: var(--accent);
    }

    .modal-content {
        border-radius: 16px;
    }

    .app-main .alert {
        border-radius: 12px;
    }

    .app-sidebar {
        width: 220px;
        flex: 0 0 220px;
        background: var(--company-nav-grad);
        color: var(--company-nav-text);
        border-right: 1px solid color-mix(in srgb, var(--company-nav-text) 12%, transparent);
        box-shadow: inset -8px 0 20px -18px rgba(0, 0, 0, 0.5);
        padding: 10px 8px 20px;
        position: sticky;
        top: 0;
        /* align-self evita que flex estire el elemento y rompa el sticky */
        align-self: flex-start;
        height: 100vh;
        /* Si el menú es más alto que la ventana, scrollea dentro de la barra
           (antes los últimos ítems se salían del fondo) */
        overflow-y: auto;
        overscroll-behavior: contain;
    }

    /* Scrollbar discreta, en el tono del menú */
    .app-sidebar {
        scrollbar-width: thin;
        scrollbar-color: color-mix(in srgb, var(--company-nav-text) 25%, transparent) transparent;
    }

    .app-sidebar::-webkit-scrollbar {
        width: 6px;
    }

    .app-sidebar::-webkit-scrollbar-track {
        background: transparent;
    }

    .app-sidebar::-webkit-scrollbar-thumb {
        background: color-mix(in srgb, var(--company-nav-text) 22%, transparent);
        border-radius: 8px;
    }

    .app-sidebar::-webkit-scrollbar-thumb:hover {
        background: color-mix(in srgb, var(--company-nav-text) 38%, transparent);
    }

    .sidebar-brand {
        display: flex;
        align-items: center;
        gap: 8px;
        margin-bottom: 12px;
        padding: 6px 6px 10px;
        border-bottom: 1px solid color-mix(in srgb, var(--company-nav-text) 15%, transparent);
    }

    .brand-icon {
        width: 28px;
        height: 28px;
        border-radius: 8px;
        display: grid;
        place-items: center;
        color: var(--company-accent-text);
        background: var(--company-header-grad);
        box-shadow: 0 3px 8px color-mix(in srgb, var(--company-accent) 45%, transparent);
        font-size: 0.9rem;
    }

    .brand-logo {
        width: 32px;
        height: 32px;
        border-radius: 7px;
        overflow: hidden;
        flex-shrink: 0;
        background: #fff;
        box-shadow: 0 2px 6px rgba(0, 0, 0, 0.15);
        display: grid;
        place-items: center;
    }

    .brand-logo img {
        width: 100%;
        height: 100%;
        object-fit: cover;
    }

    /* Isotipo de marca (PNG transparente): se muestra completo, sin fondo */
    .brand-logo-iso {
        background: transparent;
        box-shadow: none;
    }

    .brand-logo-iso img {
        object-fit: contain;
    }

    .brand-title {
        font-weight: 700;
        font-size: 0.82rem;
        letter-spacing: 0.02em;
        line-height: 1.15;
        color: var(--company-nav-text);
    }

    .sidebar-brand small {
        font-size: 0.68rem;
    }

    .app-shell .app-sidebar .brand-title {
        text-transform: none;
    }

    .sidebar-brand small {
        color: color-mix(in srgb, var(--company-nav-text) 60%, transparent) !important;
    }

    .sidebar-section-title {
        color: color-mix(in srgb, var(--company-nav-text) 60%, transparent);
        font-size: 0.68rem;
        font-weight: 700;
        text-transform: none;
        letter-spacing: 0;
        padding: 2px 8px 4px;
    }

    /* Secciones del menú (una por sección vía --sec): ícono en un cuadro de color;
       abierta = tarjeta con un tinte de su color; el fondo del menú es el del tema. */
    .nav-section {
        margin: 0 0 4px;
        border-radius: 14px;
        border: 1px solid transparent;
        background: transparent;
        transition: background .2s ease, border-color .2s ease;
    }

    .nav-section:has(> .collapse.show),
    .nav-section:has(> .collapsing) {
        background: color-mix(in srgb, var(--sec) 6%, #ffffff);
        border-color: color-mix(in srgb, var(--sec) 26%, #ffffff);
        box-shadow: 0 2px 10px -4px color-mix(in srgb, var(--sec) 30%, transparent);
    }

    .nav-section-toggle {
        width: 100%;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 8px;
        border: 0;
        border-radius: 12px;
        padding: 6px 8px;
        font-size: 0.84rem;
        font-weight: 700;
        text-transform: none;
        letter-spacing: 0;
        /* Sobre el fondo del tema: el color de la sección mezclado con el texto del menú (claro u oscuro) */
        color: color-mix(in srgb, var(--sec) 72%, var(--company-nav-text));
        background: transparent;
        transition: background 0.2s ease;
    }

    .nav-section-toggle:hover {
        background: color-mix(in srgb, var(--sec) 10%, transparent);
    }

    /* Abierta: el título va sobre la tarjeta clara */
    .nav-section-toggle[aria-expanded="true"] {
        color: color-mix(in srgb, var(--sec) 82%, #111827);
    }

    .nav-section-label {
        display: flex;
        align-items: center;
        gap: 10px;
        min-width: 0;
    }

    .nav-sec-icon {
        position: relative;
        flex: none;
        width: 30px;
        height: 30px;
        border-radius: 9px;
        display: grid;
        place-items: center;
        color: #ffffff;
        font-size: 0.9rem;
        background: linear-gradient(135deg, color-mix(in srgb, var(--sec) 78%, #ffffff) 0%, var(--sec) 100%);
        box-shadow: 0 3px 8px -3px color-mix(in srgb, var(--sec) 70%, transparent);
    }

    /* Punto: la pantalla actual está dentro de esta sección */
    .nav-section.is-current .nav-sec-icon::after {
        content: '';
        position: absolute;
        top: -3px;
        right: -3px;
        width: 10px;
        height: 10px;
        border-radius: 50%;
        background: #22c55e;
        border: 2px solid #ffffff;
        box-shadow: 0 0 0 1px rgba(0, 0, 0, 0.08);
    }

    .nav-sec-end {
        display: flex;
        align-items: center;
        gap: 6px;
        flex: none;
    }

    /* Cantidad de pantallas de la sección (solo cerrada) */
    .nav-count {
        min-width: 22px;
        height: 18px;
        padding: 0 6px;
        border-radius: 999px;
        display: inline-grid;
        place-items: center;
        font-size: 0.68rem;
        font-weight: 700;
        color: inherit;
        background: color-mix(in srgb, var(--sec) 16%, transparent);
    }

    .nav-section-toggle[aria-expanded="true"] .nav-count {
        display: none;
    }

    .nav-chevron {
        font-size: 0.7rem;
        transition: transform 0.2s ease;
    }

    .nav-section-toggle[aria-expanded="true"] .nav-chevron {
        transform: rotate(180deg);
    }

    .nav-section .collapse,
    .nav-section .collapsing {
        background: transparent;
    }

    /* Pantallas de la sección: con una guía vertical bajo el ícono */
    .nav-section-items {
        margin: 2px 8px 8px 22px;
        padding: 0 0 0 10px;
        border-left: 2px solid color-mix(in srgb, var(--sec) 22%, transparent);
    }

    .nav-section .app-link {
        color: #374151;
        padding: 6px 8px;
        border-radius: 8px;
    }

    .nav-section .app-link i {
        color: color-mix(in srgb, var(--sec) 85%, #111827);
        margin-right: 4px;
    }

    .nav-section .app-link:hover {
        background: color-mix(in srgb, var(--sec) 10%, #ffffff);
        color: #111827;
        transform: none;
    }

    .nav-section .app-link.active {
        background: color-mix(in srgb, var(--sec) 15%, #ffffff);
        color: color-mix(in srgb, var(--sec) 85%, #111827);
        border-color: transparent;
        box-shadow: none;
        font-weight: 600;
    }

    .nav-section .app-link.active i {
        color: var(--sec);
    }

    /* Ítem no construido: deshabilitado con badge "Próx." */
    .nav-section .app-link.disabled {
        color: #9ca3af;
        cursor: default;
        opacity: 0.85;
    }

    .nav-section .app-link.disabled:hover {
        background: transparent;
        color: #9ca3af;
    }

    .nav-section .app-link.disabled i {
        color: #c4c4c4;
    }

    .nav-badge {
        font-size: 0.55rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.03em;
        color: #9ca3af;
        background: #eef0f2;
        border-radius: 10px;
        padding: 1px 5px;
    }

    .app-link {
        position: relative;
        border-radius: 6px;
        padding: 6px 9px;
        color: color-mix(in srgb, var(--company-nav-text) 82%, transparent);
        border: 1px solid transparent;
        font-size: 0.82rem;
        transition: all 0.18s ease;
    }

    .app-link:hover {
        background: color-mix(in srgb, var(--company-nav-text) 10%, transparent);
        color: var(--company-nav-text);
        transform: translateX(2px);
    }

    .app-link.active {
        background: var(--company-header-grad);
        border-color: transparent;
        color: var(--company-accent-text);
        font-weight: 600;
        box-shadow: 0 6px 16px -4px color-mix(in srgb, var(--company-accent) 55%, transparent);
    }

    .app-link.active:hover {
        color: var(--company-accent-text);
        transform: none;
    }

    .app-link.active i {
        color: var(--company-accent-text);
    }

    /* Menú móvil (offcanvas): hereda los colores del menú de navegación */
    #appSidebarMobile {
        background: var(--company-nav-grad);
        color: var(--company-nav-text);
    }

    #appSidebarMobile .offcanvas-title {
        color: var(--company-nav-text);
    }

    #appSidebarMobile .offcanvas-header {
        border-bottom: 1px solid color-mix(in srgb, var(--company-nav-text) 15%, transparent);
    }

    .app-main {
        flex: 1;
        /* Los márgenes negativos de .app-topbar dependen de este padding */
        padding: 12px 16px 20px;
        min-width: 0;
    }

    .app-topbar {
        background: var(--company-header-grad);
        color: var(--company-header-text);
        border: 0;
        border-radius: 0;
        padding: 6px 12px;
        margin-left: -16px;
        margin-right: -16px;
        margin-top: -12px;
        margin-bottom: 1rem !important;
        box-shadow: 0 4px 18px -6px rgba(0, 0, 0, 0.35);
    }

    .topbar-label {
        color: var(--company-header-text);
        font-size: 0.78rem;
        font-weight: 500;
    }

    .topbar-separator {
        color: color-mix(in srgb, var(--company-header-text) 55%, transparent);
        font-size: 0.8rem;
    }

    /* Solo los textos sobre el encabezado: los menús desplegables tienen fondo blanco. */
    .app-topbar .text-muted:not(.dropdown-menu *) {
        color: color-mix(in srgb, var(--company-header-text) 70%, transparent) !important;
    }

    .profile-menu { min-width: 260px; padding-top: 0; overflow: hidden; }
    .profile-menu-head {
        display: flex; align-items: center; gap: .65rem;
        padding: .8rem 1rem; background: #f8f9fb; color: #212529;
    }
    .profile-menu .min-w-0 { min-width: 0; }
    .profile-avatar {
        flex: 0 0 38px; width: 38px; height: 38px; border-radius: 50%;
        display: grid; place-items: center; font-weight: 700; font-size: .85rem;
        background: var(--company-header-grad); color: var(--company-header-text);
    }
    .profile-menu .dropdown-item { font-size: .88rem; }

    .app-topbar .btn-outline-light {
        color: var(--company-header-text);
        border-color: color-mix(in srgb, var(--company-header-text) 35%, transparent);
    }

    .app-topbar .btn-outline-light:hover {
        background: color-mix(in srgb, var(--company-header-text) 18%, transparent);
        color: var(--company-header-text);
    }

    .btn-icon {
        width: 28px;
        height: 28px;
        border-radius: 7px;
        border: 1px solid color-mix(in srgb, var(--company-header-text) 25%, transparent);
        background: color-mix(in srgb, var(--company-header-text) 14%, transparent);
        color: var(--company-header-text);
        display: grid;
        place-items: center;
        padding: 0;
    }

    .btn-icon:hover {
        background: color-mix(in srgb, var(--company-header-text) 24%, transparent);
        color: var(--company-header-text);
    }

    .btn-logout {
        border: 1px solid color-mix(in srgb, var(--company-header-text) 30%, transparent);
        background: color-mix(in srgb, var(--company-header-text) 14%, transparent);
        color: var(--company-header-text);
        border-radius: 7px;
        padding: 4px 9px;
        font-size: 0.76rem;
    }

    .btn-logout:hover {
        background: color-mix(in srgb, var(--company-header-text) 24%, transparent);
        color: var(--company-header-text);
    }

    /* Punto verde: la caja del usuario está abierta. */
    .cash-dot {
        display: inline-block;
        width: 7px;
        height: 7px;
        margin-left: 3px;
        border-radius: 50%;
        background: #22c55e;
        box-shadow: 0 0 0 2px color-mix(in srgb, var(--company-header-text) 25%, transparent);
        vertical-align: middle;
    }

    /* ── Campanita ── */
    .notif-badge {
        position: absolute; top: -6px; right: -7px;
        min-width: 17px; height: 17px; padding: 0 4px; border-radius: 9px;
        background: #dc3545; color: #fff; font-size: .62rem; font-weight: 700; line-height: 17px; text-align: center;
        box-shadow: 0 0 0 2px var(--company-header-bg);
    }
    #notifBell.has-news .bi-bell { animation: notif-ring 1.6s ease-in-out 1; transform-origin: 50% 10%; }
    @keyframes notif-ring { 0%,100% { transform: rotate(0); } 15%,45% { transform: rotate(14deg); } 30%,60% { transform: rotate(-14deg); } 75% { transform: rotate(5deg); } }
    .notif-menu { width: 360px; max-width: calc(100vw - 24px); overflow: hidden; }
    .notif-loading { padding: 1.2rem; text-align: center; color: #6b7280; font-size: .85rem; }
    .notif-head { padding: .7rem .9rem .5rem; border-bottom: 1px solid var(--app-border); background: #fdf9fb; }
    .notif-tabs { display: flex; gap: .35rem; margin-top: .45rem; }
    .notif-tab {
        border: 1px solid var(--app-border); background: #fff; color: #5b4a55; border-radius: 20px;
        padding: .2rem .75rem; font-size: .8rem; display: inline-flex; align-items: center; gap: .35rem;
    }
    .notif-tab.active { background: var(--accent); border-color: var(--accent); color: #fff; }
    .notif-pill { background: rgba(0,0,0,.08); border-radius: 10px; padding: 0 .4rem; font-size: .7rem; font-weight: 700; }
    .notif-tab.active .notif-pill { background: rgba(255,255,255,.25); }
    .notif-pill-new { background: #dc3545; color: #fff; }
    .notif-pane { max-height: 380px; overflow-y: auto; }
    .notif-item {
        display: flex; align-items: center; gap: .65rem; padding: .65rem .9rem;
        color: #212529; text-decoration: none; border-bottom: 1px solid #f4ecf0; position: relative;
    }
    .notif-item:hover { background: #fdf6fa; color: #212529; }
    .notif-item.is-new { background: color-mix(in srgb, var(--accent) 6%, #fff); }
    .notif-item .min-w-0 { min-width: 0; flex: 1; }
    .notif-icon {
        flex: 0 0 34px; width: 34px; height: 34px; border-radius: 10px; display: grid; place-items: center;
        color: var(--lvl); background: color-mix(in srgb, var(--lvl) 13%, #fff); font-size: 1rem;
    }
    .notif-title { display: block; font-size: .86rem; font-weight: 600; line-height: 1.25; }
    .notif-detail { display: block; font-size: .76rem; color: #6b7280; margin-top: 2px; line-height: 1.3; }
    .notif-detail .badge { font-size: .62rem; font-weight: 600; }
    .notif-go { color: #c4b5be; font-size: .75rem; }
    .notif-dot { flex: 0 0 8px; width: 8px; height: 8px; border-radius: 50%; background: #dc3545; }
    .notif-empty { padding: 1.6rem 1rem; text-align: center; }
    .notif-empty > i { font-size: 1.8rem; color: #22c55e; display: block; margin-bottom: .2rem; }
    .notif-pane[data-pane="updates"] .notif-empty > i { color: var(--accent); }
    .notif-foot { display: block; padding: .6rem .9rem; font-size: .8rem; text-align: center; text-decoration: none; background: #fdf9fb; }

    @media (max-width: 991.98px) {
        .app-sidebar {
            display: none;
        }

        .app-main {
            padding: 16px;
        }

        .app-topbar {
            margin-left: -16px;
            margin-right: -16px;
            margin-top: -16px;
        }
    }

    /* ── Menú plegado (botón ☰ de escritorio): barra angosta de íconos ── */
    .app-sidebar { transition: width .2s ease, flex-basis .2s ease, padding .2s ease; }

    @media (min-width: 992px) {
        html.sidebar-collapsed .app-sidebar {
            width: 64px;
            flex-basis: 64px;
            padding: 10px 6px 20px;
            overflow-x: hidden;
        }
        html.sidebar-collapsed .sidebar-brand { justify-content: center; padding: 6px 0 10px; }
        html.sidebar-collapsed .sidebar-brand > div:not(.brand-logo):not(.brand-icon),
        html.sidebar-collapsed .app-sidebar .sidebar-section-title,
        html.sidebar-collapsed .app-sidebar .nav-text,
        html.sidebar-collapsed .app-sidebar .nav-chevron,
        html.sidebar-collapsed .app-sidebar .nav-section .collapse,
        html.sidebar-collapsed .app-sidebar .nav-section .collapsing { display: none !important; }

        html.sidebar-collapsed .app-sidebar .nav-section-items { margin: 0; padding: 0; border: 0; }
        html.sidebar-collapsed .app-sidebar .app-link:hover { transform: none; }

        /* Cada sección: solo su cuadro de color, centrado (sin tarjeta ni contador) */
        html.sidebar-collapsed .app-sidebar .nav-section,
        html.sidebar-collapsed .app-sidebar .nav-section:has(> .collapse.show) {
            margin: 0 0 6px;
            border-color: transparent;
            background: transparent;
            box-shadow: none;
        }
        html.sidebar-collapsed .app-sidebar .nav-sec-end { display: none !important; }
        html.sidebar-collapsed .app-sidebar .nav-section-toggle,
        html.sidebar-collapsed .app-sidebar .nav-section-toggle[aria-expanded="true"] {
            justify-content: center;
            padding: 5px 0;
            background: transparent;
        }
        html.sidebar-collapsed .app-sidebar .nav-sec-icon { width: 36px; height: 36px; border-radius: 11px; font-size: 1.05rem; }
        /* Con su menú flotante abierto: un halo de su color */
        html.sidebar-collapsed .app-sidebar .nav-section-toggle.is-open {
            background: color-mix(in srgb, var(--sec) 16%, transparent);
        }
    }

    /* Menú flotante de una sección con la barra plegada */
    .nav-flyout {
        position: fixed;
        z-index: 1045;
        min-width: 210px;
        max-height: calc(100vh - 16px);
        overflow-y: auto;
        background: #ffffff;
        border: 1px solid color-mix(in srgb, var(--sec) 25%, transparent);
        border-radius: 10px;
        box-shadow: 0 12px 30px -8px rgba(0, 0, 0, .25);
        animation: navFlyIn .12s ease-out;
    }
    .nav-flyout[hidden] { display: none; }
    .nav-flyout-title {
        padding: 8px 12px;
        font-size: .7rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: .04em;
        color: #ffffff;
        background: linear-gradient(135deg, color-mix(in srgb, var(--sec) 88%, #ffffff) 0%, var(--sec) 100%);
    }
    .nav-flyout .nav-section-items { padding: 4px; margin: 0; border: 0; }
    .nav-flyout .app-link { color: #4b5563; padding: 6px 10px; white-space: nowrap; }
    .nav-flyout .app-link i { color: var(--sec); }
    .nav-flyout .app-link:hover { background: color-mix(in srgb, var(--sec) 10%, #ffffff); color: #111827; transform: none; }
    .nav-flyout .app-link.active { background: color-mix(in srgb, var(--sec) 14%, #ffffff); color: var(--sec); box-shadow: none; font-weight: 600; }
    .nav-flyout .app-link.active i { color: var(--sec); }
    .nav-flyout .app-link.disabled { color: #9ca3af; }
    @keyframes navFlyIn { from { opacity: 0; transform: translateX(-4px); } to { opacity: 1; transform: none; } }
</style>
@endpush

@push('scripts')
<script>
    // Campanita: contador al cargar (y cada 5 minutos), panel al abrir y
    // novedades marcadas como vistas al mirar su pestaña.
    (function () {
        var bell = document.getElementById('notifBell');
        if (!bell) return;
        var badge = bell.querySelector('.notif-badge');
        var menu = bell.querySelector('.notif-menu');
        var count = 0;

        function paint(n) {
            count = Math.max(0, n);
            badge.textContent = count > 99 ? '99+' : count;
            badge.classList.toggle('d-none', count === 0);
            bell.querySelector('button').title = count ? 'Notificaciones (' + count + ')' : 'Notificaciones';
        }

        function refresh(first) {
            fetch(bell.dataset.summary, { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
                .then(function (r) { return r.ok ? r.json() : null; })
                .then(function (d) {
                    if (!d) return;
                    paint(d.count);
                    if (first && d.unread) bell.classList.add('has-news');
                })
                .catch(function () {});
        }

        function markSeen(panel) {
            var unread = parseInt(panel.dataset.unread || '0', 10);
            if (!unread) return;
            panel.dataset.unread = '0';
            fetch(bell.dataset.seen, {
                method: 'POST', credentials: 'same-origin',
                headers: { 'X-CSRF-TOKEN': bell.dataset.csrf, 'Accept': 'application/json' }
            }).then(function (r) {
                if (!r.ok) return;
                paint(count - unread);
                var pill = panel.querySelector('[data-test="unread-pill"]');
                if (pill) pill.remove();
                bell.classList.remove('has-news');
            }).catch(function () {});
        }

        function show(panel, tab) {
            panel.querySelectorAll('.notif-tab').forEach(function (b) { b.classList.toggle('active', b.dataset.tab === tab); });
            panel.querySelectorAll('.notif-pane').forEach(function (p) { p.hidden = p.dataset.pane !== tab; });
            if (tab === 'updates') markSeen(panel);
        }

        bell.addEventListener('show.bs.dropdown', function () {
            fetch(bell.dataset.panel, { credentials: 'same-origin' })
                .then(function (r) { return r.ok ? r.text() : Promise.reject(); })
                .then(function (html) {
                    menu.innerHTML = html;
                    var panel = menu.querySelector('.notif-panel');
                    panel.querySelectorAll('.notif-tab').forEach(function (b) {
                        b.addEventListener('click', function () { show(panel, b.dataset.tab); });
                    });
                    // El contador puede haber cambiado desde que se cargó la página.
                    paint(panel.querySelectorAll('[data-pane="alerts"] .notif-item').length + parseInt(panel.dataset.unread || '0', 10));
                    show(panel, panel.dataset.start);
                })
                .catch(function () {
                    menu.innerHTML = '<div class="notif-loading">No se pudieron cargar las notificaciones.</div>';
                });
        });

        refresh(true);
        setInterval(function () { if (!document.hidden) refresh(false); }, 300000);
    })();
</script>
@endpush
@endsection
