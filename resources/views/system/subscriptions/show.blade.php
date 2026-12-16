@extends('layouts.app')

@section('title', 'Suscripción')

@section('page')
<div class="container-fluid" style="max-width: 1000px;">
    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
        <div>
            <h1 class="mb-1"><i class="bi bi-card-checklist"></i> Suscripción</h1>
            <p class="text-muted mb-0">Empresa: <strong>{{ $company->name }}</strong></p>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('subscriptions.index') }}" class="btn btn-outline-secondary"><i class="bi bi-arrow-left"></i> Volver</a>
            <a href="{{ route('subscriptions.edit', $company) }}" class="btn btn-outline-primary"><i class="bi bi-arrow-repeat"></i> Cambiar plan</a>
        </div>
    </div>

    @if(!$subscription)
        <div class="alert alert-warning">Esta empresa no tiene un plan asignado. <a href="{{ route('subscriptions.edit', $company) }}">Asignar plan</a>.</div>
    @else
        @php $status = $subscription->computedStatus(); $end = $subscription->effectiveEndsAt(); @endphp
        <div class="row g-3 mb-4">
            <div class="col-md-3">
                <div class="card border-0 shadow-sm h-100"><div class="card-body">
                    <div class="text-muted small">Plan</div>
                    <div class="fw-bold">{{ $subscription->plan?->name }}</div>
                    <div class="small text-muted">{{ number_format($subscription->plan->price, 2) }} {{ $subscription->plan->currency }} / {{ $subscription->plan->billing_days }} días</div>
                </div></div>
            </div>
            <div class="col-md-3">
                <div class="card border-0 shadow-sm h-100"><div class="card-body">
                    <div class="text-muted small">Estado</div>
                    <div>@include('system.subscriptions._status', ['status' => $status])</div>
                </div></div>
            </div>
            <div class="col-md-3">
                <div class="card border-0 shadow-sm h-100"><div class="card-body">
                    <div class="text-muted small">Vence</div>
                    <div class="fw-bold">{{ $end ? $end->format('d/m/Y') : '—' }}</div>
                    <div class="small text-muted">{{ $subscription->ends_at ? 'Pagado' : 'En prueba' }}</div>
                </div></div>
            </div>
            <div class="col-md-3">
                <div class="card border-0 shadow-sm h-100"><div class="card-body">
                    <div class="text-muted small">Días restantes</div>
                    <div class="fw-bold">{{ $subscription->daysLeft() !== null ? $subscription->daysLeft() : '—' }}</div>
                </div></div>
            </div>
        </div>

        {{-- Overrides por empresa --}}
        @php $planFeats = $subscription->plan?->features; $featOverride = $subscription->features_override; @endphp
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-body p-4">
                <h6 class="fw-bold mb-3"><i class="bi bi-sliders"></i> Personalización de esta empresa (overrides)</h6>
                <p class="text-muted small mb-3">Deja un límite vacío para heredar el del plan. Los overrides ganan al plan solo para esta empresa.</p>
                <form action="{{ route('subscriptions.overrides', $company) }}" method="POST">
                    @csrf
                    @method('PUT')
                    <div class="row g-3">
                        <div class="col-md-2">
                            <label class="form-label small">Sucursales</label>
                            <input type="number" min="0" name="max_branches_override" class="form-control no-uppercase" value="{{ old('max_branches_override', $subscription->max_branches_override) }}" placeholder="{{ $subscription->plan?->max_branches ?? '∞' }}">
                        </div>
                        <div class="col-md-2">
                            <label class="form-label small">Personal</label>
                            <input type="number" min="0" name="max_personal_override" class="form-control no-uppercase" value="{{ old('max_personal_override', $subscription->max_personal_override) }}" placeholder="{{ $subscription->plan?->max_personal ?? '∞' }}">
                        </div>
                        <div class="col-md-2">
                            <label class="form-label small">Cajas</label>
                            <input type="number" min="0" name="max_cajas_override" class="form-control no-uppercase" value="{{ old('max_cajas_override', $subscription->max_cajas_override) }}" placeholder="{{ $subscription->plan?->max_cajas ?? '∞' }}">
                        </div>
                        <div class="col-md-2">
                            <label class="form-label small">Usuarios</label>
                            <input type="number" min="0" name="max_users_override" class="form-control no-uppercase" value="{{ old('max_users_override', $subscription->max_users_override) }}" placeholder="{{ $subscription->plan?->max_users ?? '∞' }}">
                        </div>
                        <div class="col-md-2">
                            <label class="form-label small">Productos</label>
                            <input type="number" min="0" name="max_products_override" class="form-control no-uppercase" value="{{ old('max_products_override', $subscription->max_products_override) }}" placeholder="∞">
                        </div>
                        <div class="col-md-2">
                            <label class="form-label small">Días de gracia</label>
                            <input type="number" min="0" name="grace_days" class="form-control no-uppercase" value="{{ old('grace_days', $subscription->grace_days) }}" placeholder="{{ config('saas.grace_days', 5) }}">
                        </div>
                    </div>

                    <div class="form-check form-switch mt-3">
                        <input class="form-check-input" type="checkbox" name="use_features_override" value="1" id="use_feat" {{ $featOverride !== null ? 'checked' : '' }} onchange="document.getElementById('feat-box').style.display=this.checked?'':'none'">
                        <label class="form-check-label" for="use_feat">Personalizar módulos de esta empresa (ignora los del plan)</label>
                    </div>
                    <div id="feat-box" class="row g-2 mt-1" style="{{ $featOverride !== null ? '' : 'display:none;' }}">
                        @foreach(\App\Models\Plan::MODULES as $key => $label)
                            <div class="col-md-3">
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="features_override[]" value="{{ $key }}"
                                           {{ in_array($key, $featOverride ?? $planFeats ?? []) ? 'checked' : '' }}>
                                    <label class="form-check-label">{{ $label }}</label>
                                </div>
                            </div>
                        @endforeach
                    </div>

                    <div class="mt-3">
                        <button class="btn btn-outline-primary" type="submit"><i class="bi bi-save"></i> Guardar overrides</button>
                    </div>
                </form>
            </div>
        </div>

        {{-- Registrar pago --}}
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-body p-4">
                <h6 class="fw-bold mb-3"><i class="bi bi-cash-coin"></i> Registrar pago manual</h6>
                @if($errors->any())
                    <div class="alert alert-danger"><ul class="mb-0 ps-3">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
                @endif
                <form action="{{ route('subscription-payments.store', $company) }}" method="POST" enctype="multipart/form-data">
                    @csrf
                    <div class="row g-3">
                        <div class="col-md-3">
                            <label class="form-label">Monto <span class="text-danger">*</span></label>
                            <input type="number" step="0.01" min="0" name="amount" class="form-control no-uppercase" value="{{ old('amount', $subscription->plan->price) }}" required>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Método <span class="text-danger">*</span></label>
                            <select name="method" class="form-select" required>
                                @foreach(config('saas.payment_methods') as $key => $label)
                                    <option value="{{ $key }}">{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Referencia</label>
                            <input type="text" name="reference" class="form-control no-uppercase" value="{{ old('reference') }}" placeholder="N° comprobante">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Fecha de pago</label>
                            <input type="date" name="paid_at" class="form-control no-uppercase" value="{{ old('paid_at', now()->toDateString()) }}">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Comprobante (imagen)</label>
                            <input type="file" name="proof" accept="image/*" class="form-control no-uppercase" data-camera>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Notas</label>
                            <input type="text" name="notes" class="form-control" value="{{ old('notes') }}">
                        </div>
                        <div class="col-12">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="confirm_now" value="1" id="confirm_now" checked>
                                <label class="form-check-label" for="confirm_now">Confirmar de inmediato y renovar la suscripción</label>
                            </div>
                        </div>
                    </div>
                    <div class="mt-3">
                        <button class="btn btn-primary" type="submit"><i class="bi bi-plus-circle"></i> Registrar pago</button>
                    </div>
                </form>
            </div>
        </div>

        {{-- Historial de pagos --}}
        <div class="card border-0 shadow-sm">
            <div class="card-body p-0">
                <div class="p-3"><h6 class="fw-bold mb-0"><i class="bi bi-receipt"></i> Historial de pagos</h6></div>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th class="ps-3">Fecha</th>
                                <th class="text-end">Monto</th>
                                <th>Método</th>
                                <th>Referencia</th>
                                <th>Periodo</th>
                                <th class="text-center">Estado</th>
                                <th class="text-end pe-3">Acciones</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($payments as $p)
                                <tr>
                                    <td class="ps-3">{{ optional($p->paid_at)->format('d/m/Y') }}</td>
                                    <td class="text-end fw-semibold">{{ number_format($p->amount, 2) }} {{ $p->currency }}</td>
                                    <td>{{ config('saas.payment_methods')[$p->method] ?? $p->method }}</td>
                                    <td>
                                        {{ $p->reference ?: '—' }}
                                        @if($p->proof)<a href="{{ asset('storage/'.$p->proof) }}" target="_blank" class="ms-1"><i class="bi bi-paperclip"></i></a>@endif
                                        @if($p->notes)<i class="bi bi-chat-left-text text-muted ms-1" title="{{ $p->notes }}" data-test="notes-{{ $p->id }}"></i>@endif
                                    </td>
                                    <td class="small" data-test="period-{{ $p->id }}">
                                        {{ $p->period_start ? $p->period_start->format('d/m/y').' → '.$p->period_end->format('d/m/y') : '—' }}
                                        @if($p->period_start && $p->period_end)<div class="text-muted">{{ (int) $p->period_start->diffInDays($p->period_end) }} días</div>@endif
                                    </td>
                                    <td class="text-center">
                                        <span class="badge {{ ['pending'=>'bg-warning text-dark','confirmed'=>'bg-success','rejected'=>'bg-danger'][$p->status] ?? 'bg-secondary' }}">
                                            {{ ['pending'=>'Pendiente','confirmed'=>'Confirmado','rejected'=>'Rechazado'][$p->status] ?? $p->status }}
                                        </span>
                                    </td>
                                    <td class="text-end pe-3">
                                        @if($p->status === 'pending')
                                            <form action="{{ route('subscription-payments.confirm', $p) }}" method="POST" class="d-inline">
                                                @csrf
                                                <button class="btn btn-sm btn-outline-success" title="Confirmar"><i class="bi bi-check-lg"></i></button>
                                            </form>
                                            <form action="{{ route('subscription-payments.reject', $p) }}" method="POST" class="d-inline" onsubmit="return confirm('¿Rechazar este pago?')">
                                                @csrf
                                                <button class="btn btn-sm btn-outline-danger" title="Rechazar"><i class="bi bi-x-lg"></i></button>
                                            </form>
                                        @endif
                                        @if($p->periodEditable())
                                            @include('system.subscriptions._period_button', ['payment' => $p, 'subscription' => $subscription, 'payments' => $payments])
                                        @endif
                                        {{-- Eliminar: el aviso dice qué pasará; si es grave (quedaría vencida o en gracia) no se permite. --}}
                                        @php $impact = $impacts[$p->id]; @endphp
                                        <button type="button" class="btn btn-sm {{ $impact['allowed'] ? 'btn-outline-secondary' : 'btn-outline-secondary opacity-50' }}"
                                                title="{{ $impact['allowed'] ? 'Eliminar' : 'No se puede eliminar' }}"
                                                data-bs-toggle="modal" data-bs-target="#delete-payment"
                                                data-action="{{ route('subscription-payments.destroy', $p) }}"
                                                data-summary="{{ optional($p->paid_at)->format('d/m/Y') }} · {{ number_format($p->amount, 2) }} {{ $p->currency }} · {{ config('saas.payment_methods')[$p->method] ?? $p->method }} · {{ ['pending'=>'Pendiente','confirmed'=>'Confirmado','rejected'=>'Rechazado'][$p->status] ?? $p->status }}"
                                                data-level="{{ $impact['level'] }}" data-title="{{ $impact['title'] }}" data-text="{{ $impact['text'] }}"
                                                data-allowed="{{ $impact['allowed'] ? '1' : '0' }}">
                                            <i class="bi bi-trash"></i>
                                        </button>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="7" class="text-center py-4 text-muted">Sin pagos registrados.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    @endif
</div>

@include('system.subscriptions._period_modal')

{{-- Aviso antes de eliminar un pago --}}
<div class="modal fade" id="delete-payment" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content border-0 shadow" method="POST" id="delete-payment-form">
            @csrf
            @method('DELETE')
            <div class="modal-header border-0 pb-0">
                <h5 class="modal-title fw-bold"><i class="bi bi-trash text-danger"></i> Eliminar pago</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <div class="small text-muted mb-2" id="dp-summary"></div>
                <div class="alert mb-0" id="dp-alert">
                    <div class="fw-bold mb-1" id="dp-title"></div>
                    <div class="small" id="dp-text"></div>
                </div>
                <div class="small text-muted mt-2" id="dp-final">Esta acción no se puede deshacer.</div>
            </div>
            <div class="modal-footer border-0 pt-0">
                <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-danger" id="dp-submit"><i class="bi bi-trash"></i> Eliminar pago</button>
            </div>
        </form>
    </div>
</div>
@push('scripts')
<script>
document.getElementById('delete-payment')?.addEventListener('show.bs.modal', function (e) {
    var b = e.relatedTarget, allowed = b.dataset.allowed === '1';
    var icons = { info: 'bi-info-circle', warning: 'bi-exclamation-triangle', danger: 'bi-shield-x' };
    document.getElementById('delete-payment-form').action = b.dataset.action;
    document.getElementById('dp-summary').textContent = b.dataset.summary;
    document.getElementById('dp-alert').className = 'alert mb-0 alert-' + b.dataset.level;
    document.getElementById('dp-title').innerHTML = '<i class="bi ' + (icons[b.dataset.level] || 'bi-info-circle') + '"></i> ';
    document.getElementById('dp-title').append(b.dataset.title);
    document.getElementById('dp-text').textContent = b.dataset.text;
    document.getElementById('dp-submit').classList.toggle('d-none', !allowed);
    document.getElementById('dp-final').classList.toggle('d-none', !allowed);
});
</script>
@endpush
@endsection
