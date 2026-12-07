@extends('layouts.app')

@section('title', 'Manual de uso')

@php
    $norm = fn ($s) => mb_strtolower(\Illuminate\Support\Str::ascii((string) $s));
    $byModule = collect($articles)->groupBy('module');
    $moduleMeta = collect($modules)->keyBy('key');
    $hasApp = collect($articles)->contains(fn ($a) => !empty($a['app']));
@endphp

@section('page')
<div class="container-fluid manual" style="max-width: 1100px;">
    <div class="d-flex justify-content-between align-items-start mb-3 flex-wrap gap-2">
        <div>
            <h1 class="mb-1"><i class="bi bi-journal-bookmark"></i> Manual de uso</h1>
            <p class="text-muted mb-0">Paso a paso de lo que puedes hacer con tu cargo: <strong>{{ count($articles) }} temas</strong>. Si te falta algo, pídele el permiso a quien administra el salón.</p>
        </div>
        <button type="button" class="btn btn-outline-secondary d-print-none" onclick="window.print()"><i class="bi bi-printer"></i> Imprimir</button>
    </div>

    {{-- Filtros --}}
    <div class="card border-0 shadow-sm mb-3 manual-filters d-print-none">
        <div class="card-body">
            <div class="row g-2 align-items-center">
                <div class="col-lg">
                    <div class="input-group">
                        <span class="input-group-text bg-white"><i class="bi bi-search"></i></span>
                        <input type="search" id="manual-q" class="form-control no-uppercase" placeholder="¿Qué quieres hacer? Ej.: cobrar, abrir caja, cita, comisión…" value="{{ $query }}" autocomplete="off">
                    </div>
                </div>
                @if($hasApp)
                    <div class="col-lg-auto">
                        <div class="btn-group w-100" role="group" aria-label="Plataforma">
                            <input type="radio" class="btn-check" name="manual-platform" id="mp-web" value="web" checked>
                            <label class="btn btn-outline-primary" for="mp-web"><i class="bi bi-laptop"></i> En la web</label>
                            <input type="radio" class="btn-check" name="manual-platform" id="mp-app" value="app">
                            <label class="btn btn-outline-primary" for="mp-app"><i class="bi bi-phone"></i> En la app</label>
                        </div>
                    </div>
                @endif
            </div>
            <div class="manual-chips mt-3">
                <button type="button" class="manual-chip active" data-module="">Todos <span>{{ count($articles) }}</span></button>
                @foreach($modules as $m)
                    <button type="button" class="manual-chip" data-module="{{ $m['key'] }}" style="--c: {{ $m['color'] }}">
                        <i class="bi {{ $m['icon'] }}"></i> {{ $m['label'] }} <span>{{ $m['count'] }}</span>
                    </button>
                @endforeach
            </div>
        </div>
    </div>

    <div class="small text-muted mb-2 d-print-none" id="manual-count"></div>

    @foreach($byModule as $key => $list)
        @php $meta = $moduleMeta[$key]; @endphp
        <section class="manual-module mb-4" data-module="{{ $key }}" style="--c: {{ $meta['color'] }}">
            <h2 class="manual-module-title"><span class="manual-module-icon"><i class="bi {{ $meta['icon'] }}"></i></span> {{ $meta['label'] }}</h2>
            <div class="d-flex flex-column gap-2">
                @foreach($list as $a)
                    @php
                        $text = $norm(implode(' ', array_merge([$a['title'], $a['summary'], $a['keywords'] ?? '', $meta['label']],
                            $a['web']['steps'] ?? [], $a['app']['steps'] ?? [], $a['tips'] ?? [])));
                    @endphp
                    <article class="manual-article card border-0 shadow-sm" id="{{ $a['id'] }}" data-module="{{ $key }}"
                             data-platforms="{{ implode(' ', $a['platforms']) }}" data-text="{{ $text }}">
                        <button class="manual-head" type="button" data-bs-toggle="collapse" data-bs-target="#body-{{ $a['id'] }}" aria-expanded="false">
                            <div class="min-w-0">
                                <div class="manual-title">{{ $a['title'] }}</div>
                                <div class="manual-summary">{{ $a['summary'] }}</div>
                            </div>
                            <div class="d-flex align-items-center gap-2 flex-shrink-0">
                                @foreach($a['platforms'] as $p)
                                    <span class="manual-badge" title="{{ $p === 'web' ? 'Disponible en la web' : 'Disponible en la app' }}"><i class="bi {{ $p === 'web' ? 'bi-laptop' : 'bi-phone' }}"></i></span>
                                @endforeach
                                <i class="bi bi-chevron-down manual-chevron"></i>
                            </div>
                        </button>
                        <div class="collapse" id="body-{{ $a['id'] }}">
                            <div class="manual-body">
                                @foreach(['web', 'app'] as $p)
                                    @continue(empty($a[$p]))
                                    <div class="manual-platform" data-platform="{{ $p }}">
                                        <div class="manual-where">
                                            <i class="bi bi-signpost-split"></i> <strong>Dónde:</strong> {{ $a[$p]['where'] }}
                                            @if($p === 'web' && !empty($a['web']['url']))
                                                <a href="{{ $a['web']['url'] }}" class="btn btn-sm btn-primary ms-auto d-print-none">Abrir <i class="bi bi-arrow-right"></i></a>
                                            @endif
                                        </div>
                                        <ol class="manual-steps">
                                            @foreach($a[$p]['steps'] as $step)<li>{{ $step }}</li>@endforeach
                                        </ol>
                                    </div>
                                @endforeach
                                <div class="manual-platform manual-missing" data-platform-missing>
                                    <i class="bi bi-info-circle"></i> Esto se hace en la <span data-other></span>.
                                </div>
                                @if(!empty($a['tips']))
                                    <div class="manual-tips">
                                        @foreach($a['tips'] as $tip)<div><i class="bi bi-lightbulb"></i> {{ $tip }}</div>@endforeach
                                    </div>
                                @endif
                            </div>
                        </div>
                    </article>
                @endforeach
            </div>
        </section>
    @endforeach

    <div class="text-center text-muted py-5 d-none" id="manual-empty">
        <i class="bi bi-search fs-1 d-block mb-2"></i>
        No encontramos temas con esa búsqueda. Prueba con otra palabra o elige «Todos».
    </div>
</div>
@endsection

@push('styles')
<style>
    .manual-chips { display: flex; flex-wrap: wrap; gap: .4rem; }
    .manual-chip { --c: #A85585; border: 1px solid #e5e7eb; background: #fff; border-radius: 999px; padding: .3rem .75rem; font-size: .85rem; color: #374151; transition: all .15s; }
    .manual-chip i { color: var(--c); }
    .manual-chip span { background: #f3f4f6; border-radius: 999px; padding: 0 .45rem; margin-left: .2rem; font-size: .75rem; color: #6b7280; }
    .manual-chip:hover { border-color: var(--c); }
    .manual-chip.active { background: var(--c); border-color: var(--c); color: #fff; }
    .manual-chip.active i { color: #fff; }
    .manual-chip.active span { background: rgba(255,255,255,.25); color: #fff; }
    .manual-module-title { font-size: 1.05rem; font-weight: 700; display: flex; align-items: center; gap: .5rem; margin-bottom: .6rem; color: #1f2937; }
    .manual-module-icon { width: 30px; height: 30px; border-radius: 8px; display: inline-flex; align-items: center; justify-content: center; background: color-mix(in srgb, var(--c) 15%, #fff); color: var(--c); }
    .manual-article { border-left: 4px solid var(--c) !important; overflow: hidden; }
    .manual-head { width: 100%; display: flex; justify-content: space-between; align-items: center; gap: 1rem; text-align: left; background: #fff; border: 0; padding: .85rem 1rem; }
    .manual-head:hover { background: #fcf8fa; }
    .manual-title { font-weight: 600; color: #111827; }
    .manual-summary { font-size: .87rem; color: #6b7280; }
    .manual-badge { width: 26px; height: 26px; border-radius: 50%; background: #f3f4f6; color: #6b7280; display: inline-flex; align-items: center; justify-content: center; font-size: .8rem; }
    .manual-chevron { transition: transform .2s; color: #9ca3af; }
    .manual-head[aria-expanded="true"] .manual-chevron { transform: rotate(180deg); }
    .manual-body { padding: 0 1rem 1rem; }
    .manual-where { display: flex; align-items: center; gap: .4rem; flex-wrap: wrap; background: color-mix(in srgb, var(--c) 8%, #fff); border-radius: .5rem; padding: .5rem .75rem; font-size: .9rem; margin-bottom: .75rem; }
    .manual-steps { counter-reset: step; list-style: none; padding: 0; margin: 0; }
    .manual-steps li { counter-increment: step; position: relative; padding: .3rem 0 .3rem 2.2rem; }
    .manual-steps li::before { content: counter(step); position: absolute; left: 0; top: .3rem; width: 1.6rem; height: 1.6rem; border-radius: 50%;
                               background: var(--c); color: #fff; font-size: .8rem; font-weight: 700; display: flex; align-items: center; justify-content: center; }
    .manual-tips { margin-top: .75rem; background: #fffbeb; border: 1px solid #fde68a; border-radius: .5rem; padding: .5rem .75rem; font-size: .88rem; color: #92400e; }
    .manual-tips div + div { margin-top: .25rem; }
    .manual-missing { font-size: .9rem; color: #6b7280; }
    @media print {
        .manual-article .collapse { display: block !important; }
        .manual-article, .manual-module { break-inside: avoid; }
    }
</style>
@endpush

@push('scripts')
<script>
(function () {
    var q = document.getElementById('manual-q');
    var chips = document.querySelectorAll('.manual-chip');
    var articles = document.querySelectorAll('.manual-article');
    var sections = document.querySelectorAll('.manual-module');
    var count = document.getElementById('manual-count');
    var empty = document.getElementById('manual-empty');
    var module = @json($module ?? '');
    var platform = 'web';
    var norm = function (s) { return (s || '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().trim(); };

    function apply(fromTyping) {
        var words = norm(q.value).split(/\s+/).filter(Boolean);
        var shown = 0;
        articles.forEach(function (a) {
            var okModule = !module || a.dataset.module === module;
            var okText = words.every(function (w) { return a.dataset.text.indexOf(w) >= 0; });
            var visible = okModule && okText;
            a.hidden = !visible;
            if (visible) shown++;
            // Las instrucciones de la plataforma elegida; si no existe en ella, se avisa.
            var has = a.dataset.platforms.split(' ').indexOf(platform) >= 0;
            a.querySelectorAll('[data-platform]').forEach(function (p) { p.hidden = p.dataset.platform !== platform; });
            var missing = a.querySelector('[data-platform-missing]');
            missing.hidden = has;
            missing.querySelector('[data-other]').textContent = platform === 'web' ? 'app' : 'web';
        });
        sections.forEach(function (s) { s.hidden = !s.querySelector('.manual-article:not([hidden])'); });
        chips.forEach(function (c) { c.classList.toggle('active', c.dataset.module === module); });
        empty.classList.toggle('d-none', shown > 0);
        count.textContent = words.length || module ? shown + (shown === 1 ? ' tema encontrado' : ' temas encontrados') : '';
        // Con búsqueda y pocos resultados, se abren solos.
        if (fromTyping) {
            articles.forEach(function (a) {
                var body = a.querySelector('.collapse');
                var open = !a.hidden && words.length > 0 && shown <= 3;
                bootstrap.Collapse.getOrCreateInstance(body, { toggle: false })[open ? 'show' : 'hide']();
            });
        }
        var params = new URLSearchParams();
        if (module) params.set('m', module);
        if (q.value.trim()) params.set('q', q.value.trim());
        history.replaceState(null, '', location.pathname + (params.toString() ? '?' + params : '') + location.hash);
    }

    var t;
    q.addEventListener('input', function () { clearTimeout(t); t = setTimeout(function () { apply(true); }, 150); });
    chips.forEach(function (c) { c.addEventListener('click', function () { module = c.dataset.module; apply(false); }); });
    document.querySelectorAll('[name="manual-platform"]').forEach(function (r) {
        r.addEventListener('change', function () { platform = r.value; apply(false); });
    });
    apply(!!q.value.trim());

    // #tema abre ese tema.
    if (location.hash) {
        var target = document.querySelector(location.hash + '.manual-article');
        if (target) { bootstrap.Collapse.getOrCreateInstance(target.querySelector('.collapse')).show(); target.scrollIntoView({ block: 'start' }); }
    }
})();
</script>
@endpush
