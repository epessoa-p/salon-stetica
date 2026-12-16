@extends('layouts.app')

@section('title', $update->exists ? 'Editar novedad' : 'Nueva novedad')

@section('page')
<div class="container-fluid" style="max-width: 1100px;">
    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
        <div>
            <h1 class="mb-1">{{ $update->exists ? 'Editar novedad' : 'Nueva novedad' }}</h1>
            <p class="text-muted mb-0">La ven todas las empresas activas (o solo quienes tengan el permiso que elijas).</p>
        </div>
        <a href="{{ route('system-updates.index') }}" class="btn btn-outline-secondary"><i class="bi bi-arrow-left"></i> Volver</a>
    </div>

    @if($errors->any())
        <div class="alert alert-danger"><ul class="mb-0 ps-3">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
    @endif

    <div class="row g-4">
        <div class="col-lg-7">
            <form method="POST" action="{{ $update->exists ? route('system-updates.update', $update) : route('system-updates.store') }}" class="card border-0 shadow-sm">
                @csrf
                @if($update->exists) @method('PUT') @endif
                <div class="card-body p-4">
                    <div class="row g-3">
                        <div class="col-12">
                            <label class="form-label" for="title">Título <span class="text-danger">*</span></label>
                            <input type="text" id="title" name="title" class="form-control no-uppercase" maxlength="150" required
                                   value="{{ old('title', $update->title) }}" placeholder="Nueva campanita de notificaciones">
                        </div>
                        <div class="col-12">
                            <label class="form-label" for="body">Descripción</label>
                            <textarea id="body" name="body" rows="8" class="form-control no-uppercase" maxlength="5000"
                                      placeholder="Qué cambió y cómo usarlo.&#10;- Una línea que empieza con guion es una viñeta.">{{ old('body', $update->body) }}</textarea>
                            <small class="text-muted">Deja una línea en blanco para separar párrafos. Las líneas que empiezan con «- » se muestran como viñetas.</small>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="kind">Tipo <span class="text-danger">*</span></label>
                            <select id="kind" name="kind" class="form-select">
                                @foreach(\App\Models\SystemUpdate::KINDS as $key => [$label])
                                    <option value="{{ $key }}" @selected(old('kind', $update->kind) === $key)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-8">
                            <label class="form-label" for="published_at">Se muestra desde <span class="text-danger">*</span></label>
                            <input type="datetime-local" id="published_at" name="published_at" class="form-control" required
                                   value="{{ old('published_at', $update->published_at?->format('Y-m-d\TH:i')) }}">
                            <small class="text-muted">Con una fecha futura queda programada.</small>
                        </div>
                        <div class="col-md-7">
                            <label class="form-label" for="permission">Solo para quienes tienen el permiso</label>
                            <select id="permission" name="permission" class="form-select" data-search>
                                <option value="">Todos los usuarios</option>
                                @foreach($permissions as $slug => $name)
                                    <option value="{{ $slug }}" @selected(old('permission', $update->permission) === $slug)>{{ $name }} ({{ $slug }})</option>
                                @endforeach
                            </select>
                            <small class="text-muted">P. ej. una mejora de reportes, solo para quien ve reportes.</small>
                        </div>
                        <div class="col-md-5">
                            <label class="form-label" for="link">Enlace «Ver más»</label>
                            <input type="text" id="link" name="link" class="form-control no-uppercase" maxlength="255"
                                   value="{{ old('link', $update->link) }}" placeholder="/admin/reports">
                        </div>
                        <div class="col-md-7">
                            <label class="form-label" for="code">Clave</label>
                            <input type="text" id="code" name="code" class="form-control no-uppercase" maxlength="60"
                                   value="{{ old('code', $update->code) }}" placeholder="Se arma sola: fecha-y-titulo">
                            <small class="text-muted">Única. Los scripts la usan para no repetir la novedad.</small>
                        </div>
                        <div class="col-md-5 d-flex align-items-center">
                            <div class="form-check form-switch mt-3">
                                <input type="hidden" name="active" value="0">
                                <input class="form-check-input" type="checkbox" name="active" value="1" id="active" @checked(old('active', $update->active))>
                                <label class="form-check-label" for="active">Visible</label>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="card-footer bg-white d-flex justify-content-end">
                    <button class="btn btn-primary"><i class="bi bi-check-lg"></i> Guardar</button>
                </div>
            </form>
        </div>

        <div class="col-lg-5">
            <div class="small text-muted fw-semibold mb-2">Vista previa</div>
            <div class="card border-0 shadow-sm">
                <div class="card-body">
                    <span class="badge text-bg-primary mb-2" id="pv-kind"></span>
                    <h5 class="fw-bold mb-2" id="pv-title"></h5>
                    <div id="pv-body" class="small" style="color:#374151"></div>
                </div>
            </div>
        </div>
    </div>
</div>

@push('scripts')
<script>
    (function () {
        var kinds = @json(collect(\App\Models\SystemUpdate::KINDS)->map(fn ($k) => [$k[0], $k[2]]));
        var title = document.getElementById('title'), body = document.getElementById('body'), kind = document.getElementById('kind');
        function esc(s) { var d = document.createElement('div'); d.textContent = s; return d.innerHTML; }
        // Misma regla que SystemUpdate::bodyHtml(): párrafos y viñetas «- ».
        function render(text) {
            return text.trim().split(/\n\s*\n/).map(function (block) {
                var html = '', list = [], para = [];
                function flush() {
                    if (para.length) { html += '<p class="mb-2">' + para.join('<br>') + '</p>'; para = []; }
                    if (list.length) { html += '<ul class="ps-3 mb-2">' + list.map(function (l) { return '<li>' + l + '</li>'; }).join('') + '</ul>'; list = []; }
                }
                block.split('\n').forEach(function (line) {
                    line = line.trim();
                    if (!line) return;
                    var m = line.match(/^[-•*]\s+(.*)$/);
                    if (m) { if (para.length) flush(); list.push(esc(m[1])); }
                    else { if (list.length) flush(); para.push(esc(line)); }
                });
                flush();
                return html;
            }).join('');
        }
        function update() {
            var k = kinds[kind.value] || ['', 'text-bg-secondary'];
            var badge = document.getElementById('pv-kind');
            badge.textContent = k[0];
            badge.className = 'badge mb-2 ' + k[1];
            document.getElementById('pv-title').textContent = title.value || 'Título de la novedad';
            document.getElementById('pv-body').innerHTML = render(body.value) || '<span class="text-muted">Sin descripción.</span>';
        }
        [title, body, kind].forEach(function (el) { el.addEventListener('input', update); el.addEventListener('change', update); });
        update();
    })();
</script>
@endpush
@endsection
