@extends('layouts.app')

@section('title', 'Catálogo en línea')

@section('page')
<div class="container-fluid" style="max-width: 1100px;">
    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
        <div>
            <h1 class="mb-1"><i class="bi bi-qr-code"></i> Catálogo en línea</h1>
            <p class="text-muted mb-0">Una página pública con tus servicios, productos y promociones para compartir con tus clientes.</p>
        </div>
    </div>

    @if($errors->any())
        <div class="alert alert-danger"><ul class="mb-0 ps-3">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
    @endif

    @if(auth()->user()->is_super_admin)
        <form method="GET" class="card border-0 shadow-sm mb-4">
            <div class="card-body p-3">
                <label class="form-label small mb-1">Empresa</label>
                <select data-search name="company_id" class="form-select" onchange="this.form.submit()" style="max-width: 420px;">
                    <option value="">Seleccionar empresa...</option>
                    @foreach($companies as $c)
                        <option value="{{ $c->id }}" @selected($company && $company->id === $c->id)>{{ $c->name }}</option>
                    @endforeach
                </select>
            </div>
        </form>
    @endif

    @if(!$company)
        <div class="alert alert-info d-flex align-items-center gap-2"><i class="bi bi-info-circle-fill"></i> Selecciona una empresa para ver su catálogo en línea.</div>
    @else
    @php
        $url = $setting->catalog_slug ? route('public-catalog.show', $setting->catalog_slug) : null;
        $labels = ['servicios' => ['Servicios', 'bi-scissors', 'services.index'], 'productos' => ['Productos', 'bi-bag-heart', 'products.index'], 'promociones' => ['Combos y paquetes', 'bi-stars', 'combos.index']];
    @endphp

    <div class="row g-4">
        {{-- Configuración --}}
        <div class="col-lg-7">
            <form action="{{ route('catalog-settings.update') }}" method="POST" class="card border-0 shadow-sm h-100">
                @csrf @method('PUT')
                @if(auth()->user()->is_super_admin)<input type="hidden" name="company_id" value="{{ $company->id }}">@endif
                <div class="card-body p-4">
                    <fieldset @disabled(!$canEdit)>
                        <div class="publish-box mb-4 {{ old('catalog_enabled', $setting->catalog_enabled) ? 'on' : '' }}" id="publish-box">
                            <div class="form-check form-switch m-0 d-flex align-items-center gap-3">
                                <input class="form-check-input fs-4 m-0" type="checkbox" role="switch" name="catalog_enabled" value="1" id="catalog_enabled" @checked(old('catalog_enabled', $setting->catalog_enabled))>
                                <label class="form-check-label" for="catalog_enabled">
                                    <span class="fw-bold d-block">Publicar catálogo</span>
                                    <span class="small text-muted">Cualquier persona con el enlace o el QR podrá verlo. Puedes despublicarlo cuando quieras.</span>
                                </label>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label fw-semibold" for="catalog_slug">Enlace del catálogo</label>
                            <div class="input-group">
                                <span class="input-group-text small text-muted d-none d-md-flex">{{ $baseUrl }}</span>
                                <input type="text" name="catalog_slug" id="catalog_slug" class="form-control no-uppercase" maxlength="60"
                                       value="{{ old('catalog_slug', $setting->catalog_slug ?: $suggested) }}" placeholder="mi-salon" autocomplete="off" spellcheck="false">
                            </div>
                            <div class="form-text">Solo minúsculas, números y guiones. Si lo cambias, el enlace y el QR anteriores dejan de funcionar.</div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label fw-semibold" for="catalog_whatsapp">WhatsApp para consultas</label>
                            <div class="input-group">
                                <span class="input-group-text"><i class="bi bi-whatsapp text-success"></i></span>
                                <input type="text" name="catalog_whatsapp" id="catalog_whatsapp" class="form-control no-uppercase" maxlength="30"
                                       value="{{ old('catalog_whatsapp', $setting->catalog_whatsapp) }}" placeholder="{{ $company->phone ?: 'Ej: 70012345' }}">
                            </div>
                            <div class="form-text">
                                Cada servicio o producto tendrá un botón «Consultar» que abre un chat con este número.
                                @if($company->phone) Si lo dejas vacío se usa el teléfono de la empresa ({{ $company->phone }}).@else Si lo dejas vacío, no se muestran los botones de WhatsApp.@endif
                            </div>
                        </div>

                        <div class="mb-4">
                            <label class="form-label fw-semibold" for="catalog_message">Mensaje de bienvenida</label>
                            <textarea name="catalog_message" id="catalog_message" rows="2" maxlength="255" class="form-control no-uppercase"
                                      placeholder="Ej: Belleza y bienestar a tu medida. ¡Reserva tu cita!">{{ old('catalog_message', $setting->catalog_message) }}</textarea>
                            <div class="form-text">Aparece en la portada del catálogo y del PDF, debajo del nombre del salón.</div>
                        </div>

                        @if($canEdit)
                            <button class="btn btn-primary px-4" type="submit"><i class="bi bi-save"></i> Guardar</button>
                        @else
                            <div class="alert alert-light border small mb-0"><i class="bi bi-lock"></i> Solo quien puede editar las preferencias de la empresa puede cambiar el catálogo en línea.</div>
                        @endif
                    </fieldset>
                </div>
            </form>
        </div>

        {{-- Compartir --}}
        <div class="col-lg-5">
            <div class="card border-0 shadow-sm h-100 share-card">
                <div class="card-body p-4 text-center">
                    @if($published)
                        <div class="mb-3"><span class="badge rounded-pill text-bg-success"><i class="bi bi-broadcast"></i> Publicado</span></div>
                        <img src="{{ route('public-catalog.qr', ['slug' => $setting->catalog_slug, 'size' => 480]) }}" alt="Código QR del catálogo" class="share-qr mb-3">
                        <div class="input-group input-group-sm mb-3">
                            <input type="text" class="form-control no-uppercase" value="{{ $url }}" readonly id="share-url">
                            <button class="btn btn-outline-primary" type="button" id="copy-url"><i class="bi bi-clipboard"></i> Copiar</button>
                        </div>
                        <div class="d-grid gap-2">
                            <a href="{{ $url }}" target="_blank" rel="noopener" class="btn btn-primary"><i class="bi bi-box-arrow-up-right"></i> Ver catálogo</a>
                            <div class="d-flex gap-2">
                                <a href="{{ route('public-catalog.pdf', $setting->catalog_slug) }}" class="btn btn-outline-primary flex-fill"><i class="bi bi-file-earmark-pdf"></i> Descargar PDF</a>
                                <a href="{{ route('public-catalog.qr', ['slug' => $setting->catalog_slug, 'size' => 1000, 'download' => 1]) }}" class="btn btn-outline-primary flex-fill"><i class="bi bi-qr-code"></i> Descargar QR</a>
                            </div>
                            <a href="https://wa.me/?text={{ rawurlencode('Mira nuestro catálogo: ' . $url) }}" target="_blank" rel="noopener" class="btn btn-success"><i class="bi bi-whatsapp"></i> Compartir por WhatsApp</a>
                        </div>
                        <p class="small text-muted mt-3 mb-0">Imprime el QR y ponlo en recepción o en el espejo: tus clientes lo escanean con la cámara del celular.</p>
                    @else
                        <div class="share-off">
                            <i class="bi bi-qr-code-scan"></i>
                            <h6 class="fw-bold mt-2">Aún no está publicado</h6>
                            <p class="small text-muted mb-0">
                                @if(!$company->active || !$company->hasAccess())
                                    La empresa no tiene una suscripción vigente, por eso el catálogo no se puede ver.
                                @else
                                    Activa «Publicar catálogo», elige el enlace y guarda. Aquí aparecerán el QR, el enlace y el PDF para compartir.
                                @endif
                            </p>
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </div>

    {{-- Qué se muestra --}}
    <h6 class="fw-bold mt-4 mb-3">Qué se muestra en el catálogo</h6>
    <div class="row g-3">
        @foreach($summary as $key => $row)
            @continue($row === null)
            <div class="col-md-4">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-body d-flex gap-3 align-items-start">
                        <div class="sum-ico"><i class="bi {{ $labels[$key][1] }}"></i></div>
                        <div class="flex-grow-1">
                            <div class="fs-4 fw-bold lh-1">{{ $row['total'] }}</div>
                            <div class="small text-muted">{{ $labels[$key][0] }} visibles</div>
                            @if($row['without_image'] > 0)
                                <div class="small text-warning-emphasis mt-1"><i class="bi bi-image"></i> {{ $row['without_image'] }} sin imagen</div>
                            @elseif($row['total'] > 0)
                                <div class="small text-success mt-1"><i class="bi bi-check2-circle"></i> Todos con imagen</div>
                            @endif
                            @if(Route::has($labels[$key][2]))
                                <a href="{{ route($labels[$key][2]) }}" class="small">Administrar <i class="bi bi-arrow-right"></i></a>
                            @endif
                        </div>
                    </div>
                </div>
            </div>
        @endforeach
    </div>
    <p class="small text-muted mt-3"><i class="bi bi-info-circle"></i>
        Se muestran los ítems activos con «Mostrar en el catálogo en línea» marcado (en el formulario de cada uno). De los productos solo los de venta, nunca insumos;
        si no hay stock aparecen como «Agotado», sin mostrar cantidades ni costos.
    </p>
    @endif
</div>

@push('styles')
<style>
    .publish-box { border: 1.5px solid #f0e2e9; border-radius: 14px; padding: 14px 16px; background: #fdf8fa; transition: all .2s; }
    .publish-box.on { border-color: #10b981; background: #ecfdf5; }
    .share-qr { width: 220px; height: 220px; border-radius: 16px; border: 1px solid #f0e2e9; padding: 8px; background: #fff; }
    .share-off { padding: 40px 10px; color: #a85585; }
    .share-off i { font-size: 3.5rem; opacity: .6; }
    .sum-ico { width: 44px; height: 44px; border-radius: 12px; display: grid; place-items: center; background: #fbeaf2; color: #a85585; font-size: 1.25rem; flex-shrink: 0; }
</style>
@endpush

@push('scripts')
<script>
(function () {
    var sw = document.getElementById('catalog_enabled');
    if (sw) sw.addEventListener('change', function () { document.getElementById('publish-box').classList.toggle('on', sw.checked); });

    // El enlace se escribe en minúsculas, sin tildes ni espacios.
    var slug = document.getElementById('catalog_slug');
    if (slug) slug.addEventListener('input', function () {
        var pos = slug.selectionStart;
        var v = slug.value.toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '').replace(/[\s_]+/g, '-').replace(/[^a-z0-9-]/g, '').replace(/-{2,}/g, '-');
        if (v !== slug.value) { slug.value = v; slug.setSelectionRange(pos, pos); }
    });

    var copy = document.getElementById('copy-url');
    if (copy) copy.addEventListener('click', function () {
        var input = document.getElementById('share-url');
        function done() { copy.innerHTML = '<i class="bi bi-check2"></i> Copiado'; setTimeout(function () { copy.innerHTML = '<i class="bi bi-clipboard"></i> Copiar'; }, 1800); }
        if (navigator.clipboard) navigator.clipboard.writeText(input.value).then(done, function () {});
        else { input.select(); document.execCommand('copy'); done(); }
    });
})();
</script>
@endpush
@endsection
