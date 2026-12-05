@extends('layouts.app')

@section('page')
<h1><i class="bi bi-pencil"></i> Editar Empresa</h1>

@if($errors->any())
    <div class="alert alert-danger mt-3"><ul class="mb-0 ps-3">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
@endif

<div class="card mt-4">
    <div class="card-body">
        <form action="{{ route('companies.update', $company) }}" method="POST" enctype="multipart/form-data" id="company-form">
            @csrf
            @method('PUT')

            <div class="form-group mb-3">
                <label for="name" class="form-label">Nombre</label>
                <input type="text" id="name" name="name" class="form-control @error('name') is-invalid @enderror" value="{{ old('name', $company->name) }}" required
                       data-initial="{{ $company->name }}" data-label="Nombre">
                <div class="alert alert-warning small py-2 px-3 mt-2 mb-0" data-warn-for="name" hidden>
                    <i class="bi bi-exclamation-triangle-fill"></i>
                    El nombre aparece en el menú del salón, en el inicio de sesión, en el catálogo en línea y, si no hay nombre de facturación en Preferencias, en tickets y cotizaciones.
                </div>
            </div>

            <div class="form-group mb-3">
                <label for="ruc" class="form-label">RUC</label>
                <input type="text" id="ruc" name="ruc" class="form-control @error('ruc') is-invalid @enderror" value="{{ old('ruc', $company->ruc) }}"
                       data-initial="{{ $company->ruc }}" data-label="RUC">
                <div class="alert alert-warning small py-2 px-3 mt-2 mb-0" data-warn-for="ruc" hidden>
                    <i class="bi bi-exclamation-triangle-fill"></i>
                    Si no hay NIT de facturación en Preferencias, este RUC sale en los tickets, cotizaciones y liquidaciones nuevas. Verifícalo con el cliente.
                </div>
            </div>

            <div class="form-group mb-3">
                <label for="email" class="form-label">Email</label>
                <input type="email" id="email" name="email" class="form-control no-uppercase @error('email') is-invalid @enderror" value="{{ old('email', $company->email) }}">
            </div>

            <div class="form-group mb-3">
                <label for="phone" class="form-label">Teléfono</label>
                <input type="text" id="phone" name="phone" class="form-control @error('phone') is-invalid @enderror" value="{{ old('phone', $company->phone) }}">
            </div>

            <div class="form-group mb-3">
                <label for="address" class="form-label">Dirección</label>
                <input type="text" id="address" name="address" class="form-control @error('address') is-invalid @enderror" value="{{ old('address', $company->address) }}">
            </div>

            <div class="form-group mb-3">
                <label for="description" class="form-label">Descripción</label>
                <textarea id="description" name="description" class="form-control @error('description') is-invalid @enderror" rows="3">{{ old('description', $company->description) }}</textarea>
            </div>

            <div class="form-group mb-3">
                <label for="logo" class="form-label">Logo de la empresa</label>
                @if($company->logo)
                    <div class="mb-2">
                        <img src="{{ asset('storage/'.$company->logo) }}" alt="{{ $company->name }}"
                             style="height: 60px; width: 60px; object-fit: cover; border-radius: 8px; border: 1px solid #ddd;">
                    </div>
                @endif
                <input type="file" id="logo" name="logo" accept="image/*" data-camera class="form-control no-uppercase @error('logo') is-invalid @enderror">
                <small class="text-muted">Sube una imagen para reemplazar el logo actual. Formatos: JPG, PNG, WEBP o SVG. Máx. 2 MB.</small>
                @error('logo')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>

            {{-- País, zona horaria y moneda: el cliente los ve pero no los cambia; se corrigen aquí. --}}
            <div class="border rounded-3 p-3 mb-3" style="background: var(--accent-soft, #faf6f8)">
                <h6 class="fw-bold mb-1"><i class="bi bi-globe-americas"></i> País, zona horaria y moneda</h6>
                <small class="text-muted d-block mb-3">El salón los ve en Preferencias y en Mi empresa, pero solo se cambian desde aquí.</small>
                @include('system.companies.partials.region', [
                    'country'    => old('country', $setting->country),
                    'timezone'   => old('timezone', $setting->timezoneName()),
                    'currency'   => old('currency', $setting->currency ?: 'BOB'),
                    'symbol'     => old('currency_symbol', $setting->currency_symbol),
                    'editing'    => true,
                    'initial'    => ['country' => $setting->country, 'timezone' => $setting->timezoneName(), 'currency' => $setting->currency ?: 'BOB'],
                    'salesCount' => $salesCount,
                    'openCash'   => $openCash,
                    'extraCurrencies' => old('extra_currencies', $setting->extraCurrencies()),
                    'extraInUse' => $extraInUse,
                    'clock'      => now($setting->timezoneName())->format('d/m/Y H:i'),
                ])
            </div>

            @php $companySub = $company->currentSubscription(); @endphp
            <div class="alert alert-light border d-flex justify-content-between align-items-center flex-wrap gap-2">
                <div class="small">
                    <i class="bi bi-card-checklist me-1"></i>
                    <strong>Suscripción:</strong>
                    {{ $companySub?->plan?->name ?? 'Sin plan asignado' }}
                    @if($companySub) · Estado: @include('system.subscriptions._status', ['status' => $companySub->computedStatus()]) @endif
                </div>
                <a href="{{ route('subscriptions.show', $company) }}" class="btn btn-sm btn-outline-primary">Gestionar suscripción</a>
            </div>

            @include('system.companies.partials.colors', [
                'primaryColor'   => old('primary_color', $company->primary_color ?? \App\Models\Company::DEFAULT_PRIMARY_COLOR),
                'secondaryColor' => old('secondary_color', $company->secondary_color ?? \App\Models\Company::DEFAULT_SECONDARY_COLOR),
            ])

            <div class="form-group">
                <button type="submit" class="btn btn-primary">
                    <i class="bi bi-check-circle"></i> Actualizar
                </button>
                <a href="{{ route('companies.index') }}" class="btn btn-secondary">
                    <i class="bi bi-arrow-left"></i> Cancelar
                </a>
            </div>
        </form>
    </div>
</div>

<script>
(function () {
    var form = document.getElementById('company-form');
    var fields = ['name', 'ruc', 'country', 'timezone', 'currency'].map(function (id) { return document.getElementById(id); });
    var text = function (el) { return el.tagName === 'SELECT' ? (el.options[el.selectedIndex] || {}).text || '' : el.value; };
    var initialText = function (el) {
        if (el.tagName !== 'SELECT') return el.getAttribute('data-initial');
        var o = Array.prototype.find.call(el.options, function (x) { return x.value === el.getAttribute('data-initial'); });
        return o ? o.text : el.getAttribute('data-initial');
    };
    var changed = function (el) { return el.value.trim().toUpperCase() !== (el.getAttribute('data-initial') || '').trim().toUpperCase(); };

    // Aviso del nombre y del RUC al editarlos.
    ['name', 'ruc'].forEach(function (id) {
        var el = document.getElementById(id), box = document.querySelector('[data-warn-for="' + id + '"]');
        var update = function () { box.hidden = !changed(el); };
        el.addEventListener('input', update);
        update();
    });

    // Antes de guardar, confirma los cambios delicados.
    form.addEventListener('submit', function (e) {
        var list = fields.filter(changed).map(function (el) {
            return '• ' + el.getAttribute('data-label') + ': ' + (initialText(el) || '(vacío)') + '  →  ' + (text(el) || '(vacío)');
        });
        if (!list.length) return;
        var serious = fields.slice(2).some(changed);
        var NL = String.fromCharCode(10);
        var msg = 'Vas a cambiar datos delicados de la empresa:' + NL + NL + list.join(NL)
            + (serious ? NL + NL + 'El cambio de zona horaria o moneda afecta al salón desde ya y no convierte lo ya registrado.' : '')
            + NL + NL + '¿Guardar de todos modos?';
        if (!confirm(msg)) e.preventDefault();
    });
})();
</script>
@endsection
