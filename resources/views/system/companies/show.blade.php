@extends('layouts.app')

@section('title', $company->name)

@section('page')
@php
    $loginUrl = url('/login');
    $initials = collect(preg_split('/\s+/', trim($company->name)))->filter()->take(2)->map(fn ($w) => mb_substr($w, 0, 1))->implode('');
    // Íconos y botones con el color de Glamora; el del salón va en la franja (puede ser muy claro).
    $brand = '#A85585';
    $status = $subscription?->computedStatus();
    $statusMeta = [
        'trial'    => ['En prueba', 'bg-info-subtle text-info-emphasis'],
        'active'   => ['Activa', 'bg-success-subtle text-success-emphasis'],
        'grace'    => ['En gracia', 'bg-warning-subtle text-warning-emphasis'],
        'expired'  => ['Vencida', 'bg-danger-subtle text-danger-emphasis'],
        'canceled' => ['Cancelada', 'bg-secondary-subtle text-secondary-emphasis'],
    ][$status] ?? ['Sin suscripción', 'bg-secondary-subtle text-secondary-emphasis'];
    $daysLeft = $subscription?->daysLeft();
    $extra = $setting->exists ? $setting->extraCurrencies() : [];
    $cred = session('credentials');
@endphp

<div class="container-fluid" style="max-width: 1150px;">
    @if($errors->any())
        <div class="alert alert-danger"><ul class="mb-0 ps-3">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
    @endif

    {{-- Encabezado --}}
    <div class="card border-0 shadow-sm mb-3 overflow-hidden">
        <div style="height: 6px; background: linear-gradient(90deg, {{ $company->primary_color ?: $brand }}, {{ $company->secondary_color ?: '#CF7F92' }});"></div>
        <div class="card-body d-flex flex-wrap align-items-center gap-3">
            {{-- Logo; si no hay o no carga, las iniciales. --}}
            <div class="rounded-3 d-grid text-white fw-bold fs-3 flex-shrink-0 {{ $company->logo ? 'd-none' : '' }}" id="company-initials" style="width: 72px; height: 72px; place-items: center; background: {{ $brand }};">{{ $initials }}</div>
            @if($company->logo)
                <img src="{{ asset('storage/' . $company->logo) }}" alt="" class="rounded-3 border flex-shrink-0" style="width: 72px; height: 72px; object-fit: cover;"
                     onerror="this.remove(); document.getElementById('company-initials').classList.remove('d-none');">
            @endif
            <div class="flex-grow-1">
                <h1 class="h3 fw-bold mb-1">{{ $company->name }}</h1>
                <div class="d-flex flex-wrap gap-2 align-items-center small">
                    <span class="badge {{ $company->active ? 'bg-success' : 'bg-danger' }}">{{ $company->active ? 'Activa' : 'Inactiva' }}</span>
                    <span class="badge {{ $statusMeta[1] }}"><i class="bi bi-credit-card"></i> {{ $subscription?->plan?->name ?? 'Sin plan' }} · {{ $statusMeta[0] }}</span>
                    @if($company->created_at)<span class="text-muted"><i class="bi bi-calendar3"></i> Cliente desde el {{ $company->created_at->format('d/m/Y') }}</span>@endif
                </div>
            </div>
            <div class="d-flex flex-wrap gap-2">
                <a href="{{ route('companies.edit', $company) }}" class="btn btn-primary"><i class="bi bi-pencil"></i> Editar</a>
                <a href="{{ route('subscriptions.show', $company) }}" class="btn btn-outline-primary"><i class="bi bi-credit-card"></i> Suscripción</a>
                <a href="{{ route('companies.index') }}" class="btn btn-light border"><i class="bi bi-arrow-left"></i> Volver</a>
            </div>
        </div>
    </div>

    {{-- Contraseña recién creada o generada: se muestra una sola vez --}}
    @if($cred && !empty($cred['password']))
        <div class="card border-0 shadow-sm mb-3" style="border-left: 4px solid {{ $brand }} !important;">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-start flex-wrap gap-2">
                    <div>
                        <h5 class="fw-bold mb-1"><i class="bi bi-key-fill" style="color: {{ $brand }}"></i> {{ !empty($cred['reset']) ? 'Nueva contraseña generada' : 'Credenciales del administrador' }}</h5>
                        <small class="text-muted">Cópialas y entrégaselas a tu cliente ahora: <strong>la contraseña solo se ve esta vez</strong>. Si se pierde, genera otra abajo.</small>
                    </div>
                    <button type="button" class="btn btn-primary btn-sm js-copy" data-copy="#cred-new"><i class="bi bi-clipboard"></i> <span>Copiar credenciales</span></button>
                </div>
                <div class="row g-3 mt-1">
                    <div class="col-sm-6 col-lg-3"><div class="small text-muted">Usuario</div><div class="fw-bold font-monospace text-break">{{ $cred['username'] }}</div></div>
                    <div class="col-sm-6 col-lg-3"><div class="small text-muted">Correo</div><div class="fw-bold font-monospace text-break">{{ $cred['email'] }}</div></div>
                    <div class="col-sm-6 col-lg-3"><div class="small text-muted">Contraseña</div><div class="fw-bold font-monospace fs-5">{{ $cred['password'] }}</div></div>
                    <div class="col-sm-6 col-lg-3"><div class="small text-muted">Ingreso</div><div class="fw-bold font-monospace text-break">{{ $loginUrl }}</div></div>
                </div>
                @if(!empty($cred['branch']))
                    <div class="small text-muted mt-3">
                        <i class="bi bi-check2-circle text-success"></i> Se creó: {{ $cred['branch'] }} con su almacén · {{ $cred['caja'] }} · ficha de personal de {{ $cred['name'] }} (cargo Administrador, horario lun–sáb 09:00–19:00) · métodos de pago base.
                    </div>
                @endif
                <textarea id="cred-new" class="d-none no-uppercase">Glamora · {{ $cred['company'] }}
Ingreso: {{ $loginUrl }}
Usuario: {{ $cred['username'] }}
Correo: {{ $cred['email'] }}
Contraseña: {{ $cred['password'] }}</textarea>
            </div>
        </div>
    @endif

    {{-- Indicadores --}}
    <div class="row g-3 mb-3">
        @foreach([
            ['Sucursales', $branches->count(), 'bi-diagram-3', '#6366f1'],
            ['Personal', $stats['personal'], 'bi-people', '#ec4899'],
            ['Clientes', $stats['clients'], 'bi-person-hearts', '#14b8a6'],
            ['Servicios', $stats['services'], 'bi-scissors', '#a855f7'],
            ['Productos', $stats['products'], 'bi-box', '#f59e0b'],
            ['Ventas', $stats['sales'], 'bi-receipt', '#10b981'],
        ] as [$label, $value, $icon, $color])
            <div class="col-6 col-md-4 col-xl-2">
                <div class="card border-0 shadow-sm h-100"><div class="card-body py-3">
                    <div class="small text-muted"><i class="bi {{ $icon }}" style="color: {{ $color }}"></i> {{ $label }}</div>
                    <div class="fs-4 fw-bold">{{ number_format($value) }}</div>
                    @if($label === 'Ventas')<div class="small text-muted">{{ $stats['lastSale'] ? 'Última: ' . \Illuminate\Support\Carbon::parse($stats['lastSale'])->format('d/m/Y') : 'Aún sin ventas' }}</div>@endif
                </div></div>
            </div>
        @endforeach
    </div>

    @php
        $CA = \App\Services\CompanyActivity::class;
        $a = $activity;
        [$levelLabel, $levelColor] = $CA::LEVELS[$a['level']];
        $via = fn (?string $v) => $v === 'app' ? 'App' : ($v === 'web' ? 'Web' : null);
        $quota = fn (array $q) => $q[1] !== null ? "{$q[0]} de {$q[1]}" : "{$q[0]} (sin límite)";
    @endphp
    <div class="row g-3 mb-3">
        {{-- Actividad --}}
        <div class="col-lg-6">
            <div class="card border-0 shadow-sm h-100" data-test="activity-card">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <h6 class="fw-bold mb-0"><i class="bi bi-activity" style="color: {{ $brand }}"></i> Actividad</h6>
                        <span class="badge rounded-pill" style="background: {{ $levelColor }}">{{ $levelLabel }}</span>
                    </div>
                    <dl class="row small mb-0">
                        <dt class="col-5 text-muted fw-normal">Último uso</dt>
                        <dd class="col-7">
                            @if($a['last_seen_at'])
                                <span class="fw-semibold">{{ $CA::ago($a['last_seen_at']) }}</span> · {{ $a['last_seen_at']->format('d/m/Y H:i') }}
                                <div class="text-muted"><i class="bi {{ $a['last_seen_via'] === 'app' ? 'bi-phone' : 'bi-laptop' }}"></i> {{ $a['last_seen_by'] }} · {{ $via($a['last_seen_via']) }}</div>
                            @else <span class="text-muted">Sin registro todavía</span> @endif
                        </dd>
                        <dt class="col-5 text-muted fw-normal">Último inicio de sesión</dt>
                        <dd class="col-7">
                            @if($a['last_login_at'])
                                {{ $a['last_login_at']->format('d/m/Y H:i') }}
                                <div class="text-muted">{{ $a['last_login_by'] }} · {{ $via($a['last_login_via']) }}</div>
                            @else <span class="text-muted">Sin registro todavía</span> @endif
                        </dd>
                        <dt class="col-5 text-muted fw-normal">Último registro</dt>
                        <dd class="col-7">
                            @if($a['last_record_at'])
                                {{ $a['last_record'] }} · {{ $a['last_record_at']->format('d/m/Y H:i') }}
                            @else <span class="text-muted">Aún no cargó datos</span> @endif
                        </dd>
                        <dt class="col-5 text-muted fw-normal">App móvil</dt>
                        <dd class="col-7 mb-0">
                            @if($a['app_used_at'])
                                <i class="bi bi-phone text-success"></i> La usa · último uso {{ $CA::ago($a['app_used_at']) }}
                            @else <span class="text-muted">Nadie la usa todavía</span> @endif
                        </dd>
                    </dl>
                    <div class="small text-muted mt-2"><i class="bi bi-info-circle"></i> Activa: usada en los últimos {{ $CA::ACTIVE_DAYS }} días · Poco uso: hasta {{ $CA::LOW_DAYS }} días · Horas del salón.</div>
                </div>
            </div>
        </div>

        {{-- Uso del mes y cupos del plan --}}
        <div class="col-lg-6">
            <div class="card border-0 shadow-sm h-100" data-test="usage-card">
                <div class="card-body">
                    <h6 class="fw-bold mb-2"><i class="bi bi-bar-chart" style="color: {{ $brand }}"></i> Uso este mes</h6>
                    <div class="row g-2 mb-3 text-center">
                        <div class="col-4"><div class="usage-box"><div class="fs-5 fw-bold">{{ number_format($a['month']['sales']) }}</div><div class="small text-muted">ventas</div><div class="small fw-semibold">{{ $a['month']['amount'] }}</div></div></div>
                        <div class="col-4"><div class="usage-box"><div class="fs-5 fw-bold">{{ number_format($a['month']['appointments']) }}</div><div class="small text-muted">citas</div><div class="small">{{ $a['month']['attended'] }} atendidas</div></div></div>
                        <div class="col-4"><div class="usage-box"><div class="fs-5 fw-bold">{{ number_format($a['month']['new_clients']) }}</div><div class="small text-muted">clientes nuevos</div></div></div>
                    </div>
                    <div class="small fw-semibold text-muted mb-1">Cupos del plan</div>
                    <dl class="row small mb-0">
                        <dt class="col-5 text-muted fw-normal">Usuarios activos</dt><dd class="col-7">{{ $quota($a['quota']['users']) }}</dd>
                        <dt class="col-5 text-muted fw-normal">Sucursales</dt><dd class="col-7">{{ $quota($a['quota']['branches']) }}</dd>
                        <dt class="col-5 text-muted fw-normal">Personal</dt><dd class="col-7">{{ $quota($a['quota']['personal']) }}</dd>
                        <dt class="col-5 text-muted fw-normal">Cajas</dt><dd class="col-7 mb-0">{{ $quota($a['quota']['cajas']) }}</dd>
                    </dl>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-3 mb-3">
        {{-- Acceso del administrador: siempre a mano --}}
        <div class="col-lg-6">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                        <h6 class="fw-bold mb-0"><i class="bi bi-person-badge" style="color: {{ $brand }}"></i> Acceso del administrador</h6>
                        @if($admin)<button type="button" class="btn btn-outline-primary btn-sm js-copy" data-copy="#cred-access"><i class="bi bi-clipboard"></i> <span>Copiar credenciales</span></button>@endif
                    </div>
                    @if($admin)
                        <dl class="row small mb-2">
                            <dt class="col-4 text-muted fw-normal">Usuario</dt><dd class="col-8 font-monospace fw-semibold text-break">{{ $admin->name }}</dd>
                            <dt class="col-4 text-muted fw-normal">Correo</dt><dd class="col-8 font-monospace fw-semibold text-break">{{ $admin->email }}</dd>
                            <dt class="col-4 text-muted fw-normal">Contraseña</dt><dd class="col-8"><span class="text-muted">•••••••• · la que se entregó al crear</span></dd>
                            <dt class="col-4 text-muted fw-normal">Ingreso</dt><dd class="col-8 font-monospace text-break">{{ $loginUrl }}</dd>
                        </dl>
                        <div class="alert alert-light border small mb-2">
                            <i class="bi bi-shield-lock"></i> La contraseña se guarda cifrada y no se puede volver a ver. Si tu cliente no la tiene, genera una nueva y cópiala.
                        </div>
                        <button type="button" class="btn btn-warning btn-sm" data-bs-toggle="modal" data-bs-target="#reset-password"
                                data-action="{{ route('companies.reset-password', [$company, $admin]) }}" data-user="{{ $admin->name }} ({{ $admin->email }})">
                            <i class="bi bi-key"></i> Generar nueva contraseña
                        </button>
                        <textarea id="cred-access" class="d-none no-uppercase">Glamora · {{ $company->name }}
Ingreso: {{ $loginUrl }}
Usuario: {{ $admin->name }}
Correo: {{ $admin->email }}
Contraseña: la que te entregamos al crear tu cuenta</textarea>
                    @else
                        <p class="text-muted small mb-0">Esta empresa aún no tiene usuarios.</p>
                    @endif
                </div>
            </div>
        </div>

        {{-- Suscripción --}}
        <div class="col-lg-6">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body">
                    <h6 class="fw-bold mb-2"><i class="bi bi-credit-card" style="color: {{ $brand }}"></i> Suscripción</h6>
                    @if($subscription)
                        <dl class="row small mb-2">
                            <dt class="col-4 text-muted fw-normal">Plan</dt><dd class="col-8 fw-semibold">{{ $subscription->plan?->name ?? '—' }}</dd>
                            <dt class="col-4 text-muted fw-normal">Estado</dt><dd class="col-8"><span class="badge {{ $statusMeta[1] }}">{{ $statusMeta[0] }}</span></dd>
                            <dt class="col-4 text-muted fw-normal">Vence</dt>
                            <dd class="col-8">
                                {{ $subscription->effectiveEndsAt()?->format('d/m/Y') ?? '—' }}
                                @if($daysLeft !== null)<span class="small {{ $daysLeft < 0 ? 'text-danger' : ($daysLeft <= 7 ? 'text-warning-emphasis' : 'text-muted') }}"> · {{ $daysLeft < 0 ? 'hace ' . abs($daysLeft) . ' día(s)' : ($daysLeft === 0 ? 'hoy' : 'en ' . $daysLeft . ' día(s)') }}</span>@endif
                            </dd>
                            <dt class="col-4 text-muted fw-normal">Último pago</dt>
                            <dd class="col-8">
                                @if($activity['last_payment'])
                                    {{ $activity['last_payment']['amount'] }}@if($activity['last_payment']['at']) · {{ $activity['last_payment']['at']->format('d/m/Y') }}@endif
                                @else <span class="text-muted">Ninguno confirmado</span> @endif
                            </dd>
                            @if($periodPayment)
                                <dt class="col-4 text-muted fw-normal">Periodo pagado</dt>
                                <dd class="col-8" data-test="company-period">
                                    {{ $periodPayment->period_start->format('d/m/Y') }} → {{ $periodPayment->period_end->format('d/m/Y') }}
                                    <span class="text-muted">· {{ (int) $periodPayment->period_start->diffInDays($periodPayment->period_end) }} días</span>
                                </dd>
                            @endif
                        </dl>
                        <div class="d-flex flex-wrap gap-2">
                            <a href="{{ route('subscriptions.show', $company) }}" class="btn btn-outline-primary btn-sm"><i class="bi bi-cash-coin"></i> Ver pagos y renovar</a>
                            @if($periodPayment)
                                @include('system.subscriptions._period_button', ['payment' => $periodPayment, 'subscription' => $subscription, 'label' => 'Cambiar periodo', 'class' => 'btn btn-outline-secondary btn-sm'])
                            @endif
                        </div>
                    @else
                        <p class="text-muted small mb-2">Sin plan asignado: el salón no puede usar el sistema.</p>
                        <a href="{{ route('subscriptions.show', $company) }}" class="btn btn-primary btn-sm">Asignar plan</a>
                    @endif
                </div>
            </div>
        </div>

        {{-- Datos del salón --}}
        <div class="col-lg-6">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body">
                    <h6 class="fw-bold mb-2"><i class="bi bi-shop" style="color: {{ $brand }}"></i> Datos del salón</h6>
                    <dl class="row small mb-0">
                        <dt class="col-4 text-muted fw-normal">Creada el</dt>
                        <dd class="col-8" data-test="company-created">
                            @if($company->created_at)
                                {{ $company->created_at->format('d/m/Y H:i') }}
                                <span class="text-muted">· {{ $company->created_at->locale('es')->diffForHumans() }}</span>
                            @else — @endif
                        </dd>
                        <dt class="col-4 text-muted fw-normal">NIT / RUC</dt><dd class="col-8">{{ $company->ruc ?: '—' }}</dd>
                        <dt class="col-4 text-muted fw-normal">Correo</dt><dd class="col-8 text-break">@if($company->email)<a href="mailto:{{ $company->email }}">{{ $company->email }}</a>@else — @endif</dd>
                        <dt class="col-4 text-muted fw-normal">Teléfono</dt>
                        <dd class="col-8">
                            @if($company->phone)
                                {{ $company->phone }}
                                <a href="https://wa.me/{{ preg_replace('/\D+/', '', $company->phone) }}" target="_blank" rel="noopener" class="ms-1 text-success" title="WhatsApp"><i class="bi bi-whatsapp"></i></a>
                            @else — @endif
                        </dd>
                        <dt class="col-4 text-muted fw-normal">Dirección</dt><dd class="col-8">{{ $company->address ?: '—' }}</dd>
                        @if($company->description)<dt class="col-4 text-muted fw-normal">Descripción</dt><dd class="col-8">{{ $company->description }}</dd>@endif
                        <dt class="col-4 text-muted fw-normal">Colores</dt>
                        <dd class="col-8 mb-0">
                            @foreach(array_filter([$company->primary_color, $company->secondary_color]) as $color)
                                <span class="d-inline-flex align-items-center gap-1 me-2"><span class="rounded-circle border d-inline-block" style="width: 16px; height: 16px; background: {{ $color }}"></span><code>{{ $color }}</code></span>
                            @endforeach
                            @if(!$company->primary_color && !$company->secondary_color)<span class="text-muted">Los de Glamora</span>@endif
                        </dd>
                    </dl>
                </div>
            </div>
        </div>

        {{-- Región y moneda --}}
        <div class="col-lg-6">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body">
                    <h6 class="fw-bold mb-2"><i class="bi bi-globe-americas" style="color: {{ $brand }}"></i> Región y moneda</h6>
                    <dl class="row small mb-0">
                        <dt class="col-4 text-muted fw-normal">País</dt><dd class="col-8">{{ \App\Models\CompanySetting::COUNTRIES[$setting->country][0] ?? \App\Models\CompanySetting::COUNTRIES[$setting->country] ?? ($setting->country ?: '—') }}</dd>
                        <dt class="col-4 text-muted fw-normal">Zona horaria</dt><dd class="col-8">{{ $setting->timezone ? str_replace('_', ' ', $setting->timezone) : '—' }}</dd>
                        <dt class="col-4 text-muted fw-normal">Moneda base</dt><dd class="col-8">{{ $setting->currency ? \App\Models\CompanySetting::currencyName($setting->currency) . ' (' . $setting->currency_symbol . ')' : '—' }}</dd>
                        <dt class="col-4 text-muted fw-normal">También cobra en</dt>
                        <dd class="col-8 mb-0">
                            @forelse($extra as $code)<span class="badge bg-light text-dark border me-1">{{ $code }}</span>@empty<span class="text-muted">Solo su moneda base</span>@endforelse
                        </dd>
                    </dl>
                </div>
            </div>
        </div>
    </div>

    {{-- Sucursales --}}
    <div class="card border-0 shadow-sm mb-3">
        <div class="card-body">
            <h6 class="fw-bold mb-2"><i class="bi bi-diagram-3" style="color: {{ $brand }}"></i> Sucursales</h6>
            @forelse($branches as $branch)
                <div class="d-flex justify-content-between flex-wrap gap-2 py-2 {{ !$loop->last ? 'border-bottom' : '' }}">
                    <div>
                        <strong>{{ $branch->name }}</strong>
                        @unless($branch->active)<span class="badge bg-secondary ms-1">Inactiva</span>@endunless
                        <div class="small text-muted"><i class="bi bi-box-seam"></i> {{ $branch->warehouse?->name ?? 'Sin almacén' }}@if($branch->address) · {{ $branch->address }}@endif</div>
                    </div>
                    <div class="small text-muted text-nowrap">{{ $branch->cajas_count }} caja(s) · {{ $branch->personals_count }} persona(s)</div>
                </div>
            @empty
                <p class="text-muted mb-0">Sin sucursales.</p>
            @endforelse
        </div>
    </div>

    {{-- Usuarios --}}
    <div class="card border-0 shadow-sm mb-3">
        <div class="card-body p-0">
            <div class="p-3"><h6 class="fw-bold mb-0"><i class="bi bi-people" style="color: {{ $brand }}"></i> Usuarios de la empresa</h6></div>
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead class="table-light"><tr><th class="ps-3">Usuario</th><th>Correo</th><th>Rol</th><th>Último acceso</th><th class="text-center">Estado</th><th class="text-end pe-3"></th></tr></thead>
                    <tbody>
                        @forelse($users as $user)
                            <tr>
                                <td class="ps-3 fw-semibold">{{ $user->name }}@if($admin && $user->id === $admin->id) <span class="badge bg-primary-subtle text-primary-emphasis">Principal</span>@endif</td>
                                <td class="text-break">{{ $user->email }}</td>
                                <td>{{ $roles[$user->pivot->role_id] ?? '—' }}</td>
                                @php $ua = $userActivity[$user->id] ?? null; @endphp
                                <td class="small" data-test="user-seen-{{ $user->id }}">
                                    @if($ua && $ua['seen_at'])
                                        <span class="fw-semibold">{{ $CA::ago($ua['seen_at']) }}</span>
                                        <i class="bi {{ $ua['seen_via'] === 'app' ? 'bi-phone' : 'bi-laptop' }} text-muted" title="{{ $via($ua['seen_via']) }}"></i>
                                    @else <span class="text-muted">Sin registro</span> @endif
                                    <div class="text-muted">
                                        @if($ua && $ua['login_at'])Inició sesión el {{ $ua['login_at']->format('d/m/Y H:i') }}@endif
                                        @if($ua && $ua['app_at'])@if($ua['login_at']) · @endif<i class="bi bi-phone"></i> app {{ $CA::ago($ua['app_at']) }}@endif
                                    </div>
                                </td>
                                <td class="text-center"><span class="badge {{ $user->pivot->active ? 'bg-success' : 'bg-secondary' }}">{{ $user->pivot->active ? 'Activo' : 'Inactivo' }}</span></td>
                                <td class="text-end pe-3">
                                    <button type="button" class="btn btn-sm btn-outline-warning" title="Generar nueva contraseña" data-bs-toggle="modal" data-bs-target="#reset-password"
                                            data-action="{{ route('companies.reset-password', [$company, $user]) }}" data-user="{{ $user->name }} ({{ $user->email }})">
                                        <i class="bi bi-key"></i>
                                    </button>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="text-center text-muted py-4">No hay usuarios en esta empresa.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    {{-- Zona de cuidado --}}
    <div class="card border-0 shadow-sm border-danger-subtle mb-4">
        <div class="card-body d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <div class="fw-bold text-danger"><i class="bi bi-exclamation-octagon"></i> Eliminar empresa</div>
                <div class="small text-muted">Deja de estar disponible para sus usuarios. Hazlo solo si el cliente se dio de baja.</div>
            </div>
            <form action="{{ route('companies.destroy', $company) }}" method="POST" onsubmit="return confirm(@js('¿Eliminar la empresa ' . $company->name . '? Sus usuarios ya no podrán entrar.'))">
                @csrf
                @method('DELETE')
                <button type="submit" class="btn btn-outline-danger"><i class="bi bi-trash"></i> Eliminar</button>
            </form>
        </div>
    </div>
</div>

{{-- Confirmar: nueva contraseña --}}
@if($periodPayment)
    @include('system.subscriptions._period_modal')
@endif

<div class="modal fade" id="reset-password" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content border-0 shadow" method="POST" id="reset-password-form">
            @csrf
            <div class="modal-header border-0 pb-0">
                <h5 class="modal-title fw-bold"><i class="bi bi-key text-warning"></i> Generar nueva contraseña</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <p class="mb-2">Para <strong id="rp-user"></strong>.</p>
                <div class="alert alert-warning small mb-0">
                    <i class="bi bi-exclamation-triangle"></i> La contraseña actual <strong>dejará de funcionar</strong> y se cerrará su sesión en la app.
                    La nueva se mostrará una sola vez para que la copies y se la entregues.
                </div>
            </div>
            <div class="modal-footer border-0 pt-0">
                <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-warning"><i class="bi bi-key"></i> Generar</button>
            </div>
        </form>
    </div>
</div>

@push('scripts')
<script>
(function () {
    document.getElementById('reset-password')?.addEventListener('show.bs.modal', function (e) {
        document.getElementById('reset-password-form').action = e.relatedTarget.dataset.action;
        document.getElementById('rp-user').textContent = e.relatedTarget.dataset.user;
    });
    document.querySelectorAll('.js-copy').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var source = document.querySelector(btn.dataset.copy), text = source.value, label = btn.querySelector('span');
            var done = function (ok) {
                var old = label.textContent;
                label.textContent = ok ? '¡Copiado!' : 'No se pudo copiar';
                setTimeout(function () { label.textContent = old; }, 2000);
            };
            if (navigator.clipboard && window.isSecureContext) {
                navigator.clipboard.writeText(text).then(function () { done(true); }, function () { done(false); });
            } else {
                source.classList.remove('d-none'); source.select();
                var ok = false; try { ok = document.execCommand('copy'); } catch (e) {}
                source.classList.add('d-none'); done(ok);
            }
        });
    });
})();
</script>
@endpush
@push('styles')
<style>
    .usage-box { background: #fdf9fb; border: 1px solid var(--app-border); border-radius: 12px; padding: .55rem .3rem; height: 100%; }
</style>
@endpush
@endsection
