@php
    /** @var \App\Models\Company $company */
    $fmt = fn ($v) => $currency . ' ' . number_format((float) $v, 2, ',', '.');
    $waLink = fn (string $text) => $whatsapp ? 'https://wa.me/' . $whatsapp . '?text=' . rawurlencode($text) : null;
    $desc = $message ?: ($company->description ? \Illuminate\Support\Str::limit(strip_tags($company->description), 160) : 'Conoce nuestros servicios y productos.');
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>{{ $company->name }} · Catálogo</title>
    <meta name="description" content="{{ $desc }}">
    <meta name="theme-color" content="{{ $colors['primary'] }}">
    <meta property="og:type" content="website">
    <meta property="og:title" content="{{ $company->name }} · Catálogo">
    <meta property="og:description" content="{{ $desc }}">
    <meta property="og:url" content="{{ $url }}">
    @if($logo_url)<meta property="og:image" content="{{ $logo_url }}">@endif
    <link rel="icon" type="image/png" href="{{ $logo_url ?: asset('images/brand/favicon.png') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Nunito:wght@400;600;700;800&family=Playfair+Display:wght@600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
    <style>
        :root {
            --primary: {{ $colors['primary'] }};
            --soft: {{ $colors['soft'] }};
            --rose: {{ $colors['rose'] }};
            --tint: {{ $colors['tint'] }};
            --ink: #2d1b26;
            --muted: #7a6872;
            --line: #f0e2e9;
            --bg: #fdf8fa;
            --card: #ffffff;
            --wa: #1fae5b;
            --radius: 18px;
        }
        * { box-sizing: border-box; }
        html { scroll-behavior: smooth; scroll-padding-top: 130px; }
        body { margin: 0; font-family: 'Nunito', system-ui, -apple-system, 'Segoe UI', sans-serif; color: var(--ink); background: var(--bg); -webkit-font-smoothing: antialiased; }
        img { max-width: 100%; display: block; }
        button { font: inherit; }
        a { color: inherit; }
        .wrap { max-width: 1140px; margin: 0 auto; padding: 0 16px; }

        /* Portada */
        .hero { position: relative; overflow: hidden; color: #fff; background: linear-gradient(135deg, var(--primary) 0%, var(--rose) 100%); padding: 42px 0 70px; }
        .hero::before, .hero::after { content: ''; position: absolute; border-radius: 50%; background: rgba(255,255,255,.12); }
        .hero::before { width: 340px; height: 340px; top: -140px; right: -90px; }
        .hero::after { width: 220px; height: 220px; bottom: -120px; left: -60px; }
        .hero-inner { position: relative; z-index: 1; display: flex; flex-direction: column; align-items: center; text-align: center; gap: 10px; }
        .hero-logo { width: 104px; height: 104px; border-radius: 50%; background: #fff; padding: 6px; box-shadow: 0 10px 30px rgba(0,0,0,.18); }
        .hero-logo img { width: 100%; height: 100%; object-fit: cover; border-radius: 50%; }
        .hero-logo .ph { width: 100%; height: 100%; border-radius: 50%; display: grid; place-items: center; font: 700 2.6rem 'Playfair Display', serif; color: var(--primary); background: var(--tint); }
        .hero h1 { font: 700 clamp(1.8rem, 5vw, 2.7rem) / 1.15 'Playfair Display', Georgia, serif; margin: 8px 0 0; letter-spacing: .2px; }
        .hero p.msg { margin: 0; max-width: 560px; font-size: 1.05rem; opacity: .95; }
        .hero .contact { display: flex; flex-wrap: wrap; justify-content: center; gap: 8px 16px; font-size: .92rem; opacity: .95; margin-top: 2px; }
        .hero .contact span { display: inline-flex; align-items: center; gap: 6px; }
        .hero-actions { display: flex; flex-wrap: wrap; justify-content: center; gap: 10px; margin-top: 14px; }
        .btn { display: inline-flex; align-items: center; justify-content: center; gap: 8px; border: 0; border-radius: 999px; padding: 11px 20px; font-weight: 800; font-size: .95rem; text-decoration: none; cursor: pointer; transition: transform .15s, box-shadow .15s, background .15s; white-space: nowrap; }
        .btn:active { transform: scale(.97); }
        .btn-wa { background: var(--wa); color: #fff; box-shadow: 0 6px 18px rgba(31,174,91,.35); }
        .btn-wa:hover { background: #179a4e; }
        .btn-light { background: rgba(255,255,255,.95); color: var(--primary); }
        .btn-light:hover { background: #fff; box-shadow: 0 6px 18px rgba(0,0,0,.12); }
        .btn-ghost { background: rgba(255,255,255,.16); color: #fff; border: 1px solid rgba(255,255,255,.45); }
        .btn-ghost:hover { background: rgba(255,255,255,.26); }
        .btn-primary { background: var(--primary); color: #fff; }
        .btn-primary:hover { filter: brightness(.95); }
        .btn-outline { background: #fff; color: var(--primary); border: 1.5px solid var(--soft); }

        /* Barra fija: secciones + buscador */
        .bar { position: sticky; top: 0; z-index: 20; margin-top: -40px; }
        .bar-card { background: rgba(255,255,255,.96); backdrop-filter: blur(8px); border-radius: var(--radius); box-shadow: 0 8px 28px rgba(80,30,60,.10); padding: 10px; display: flex; flex-wrap: wrap; gap: 10px; align-items: center; }
        .bar.stuck .bar-card { border-radius: 0 0 var(--radius) var(--radius); }
        .tabs { display: flex; gap: 6px; overflow-x: auto; scrollbar-width: none; flex: 1 1 auto; }
        .tabs::-webkit-scrollbar { display: none; }
        .tab { flex-shrink: 0; display: inline-flex; align-items: center; gap: 7px; padding: 9px 15px; border-radius: 999px; background: transparent; border: 0; color: var(--muted); font-weight: 800; cursor: pointer; text-decoration: none; }
        .tab .n { font-size: .75rem; background: var(--tint); color: var(--primary); border-radius: 999px; padding: 1px 8px; }
        .tab.active { background: var(--primary); color: #fff; }
        .tab.active .n { background: rgba(255,255,255,.25); color: #fff; }
        .search { position: relative; flex: 1 1 240px; max-width: 100%; }
        .search i { position: absolute; left: 14px; top: 50%; transform: translateY(-50%); color: var(--muted); }
        .search input { width: 100%; border: 1.5px solid var(--line); background: var(--bg); border-radius: 999px; padding: 10px 38px 10px 40px; font: inherit; color: var(--ink); outline: none; }
        .search input:focus { border-color: var(--rose); background: #fff; }
        .search .clear { position: absolute; right: 8px; top: 50%; transform: translateY(-50%); border: 0; background: none; color: var(--muted); cursor: pointer; padding: 4px 8px; }

        /* Secciones */
        main { padding: 26px 0 40px; }
        .section { margin-bottom: 38px; }
        .section-head { display: flex; align-items: center; gap: 12px; margin: 6px 0 12px; }
        .section-head .ico { width: 42px; height: 42px; border-radius: 14px; display: grid; place-items: center; background: var(--tint); color: var(--primary); font-size: 1.25rem; }
        .section-head h2 { font: 700 1.6rem 'Playfair Display', Georgia, serif; margin: 0; }
        .chips { display: flex; gap: 8px; overflow-x: auto; scrollbar-width: none; padding: 2px 0 12px; }
        .chips::-webkit-scrollbar { display: none; }
        .chip { flex-shrink: 0; border: 1.5px solid var(--line); background: #fff; color: var(--ink); border-radius: 999px; padding: 7px 14px; font-weight: 700; font-size: .88rem; cursor: pointer; }
        .chip.active { border-color: var(--primary); background: var(--primary); color: #fff; }
        .group-title { font-weight: 800; font-size: .82rem; letter-spacing: .08em; text-transform: uppercase; color: var(--rose); margin: 16px 0 10px; display: flex; align-items: center; gap: 10px; }
        .group-title::after { content: ''; flex: 1; height: 1px; background: var(--line); }

        .grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(230px, 1fr)); gap: 16px; }
        .card { background: var(--card); border-radius: var(--radius); overflow: hidden; box-shadow: 0 2px 10px rgba(80,30,60,.06); border: 1px solid var(--line); display: flex; flex-direction: column; cursor: pointer; transition: transform .18s, box-shadow .18s; text-align: left; padding: 0; color: inherit; }
        .card:hover { transform: translateY(-3px); box-shadow: 0 12px 28px rgba(80,30,60,.12); }
        .card:focus-visible { outline: 3px solid var(--soft); outline-offset: 2px; }
        .pic { position: relative; aspect-ratio: 4 / 3; background: linear-gradient(135deg, var(--tint), var(--soft)); }
        .pic img { width: 100%; height: 100%; object-fit: cover; }
        .pic .ph { position: absolute; inset: 0; display: grid; place-items: center; font: 700 3.2rem 'Playfair Display', serif; color: var(--primary); opacity: .55; }
        .badge { position: absolute; top: 10px; left: 10px; background: rgba(255,255,255,.95); color: var(--primary); font-size: .74rem; font-weight: 800; padding: 4px 10px; border-radius: 999px; box-shadow: 0 2px 8px rgba(0,0,0,.08); }
        .badge.out { left: auto; right: 10px; background: #3b2a33; color: #fff; }
        .badge.save { top: auto; bottom: 10px; left: 10px; background: var(--wa); color: #fff; }
        .card.sold-out .pic img, .card.sold-out .pic .ph { filter: grayscale(.85); opacity: .6; }
        .body { padding: 14px 16px 16px; display: flex; flex-direction: column; gap: 6px; flex: 1; }
        .body h3 { margin: 0; font-size: 1.04rem; font-weight: 800; line-height: 1.3; }
        .meta { font-size: .84rem; color: var(--muted); display: flex; align-items: center; gap: 6px; }
        .desc { font-size: .88rem; color: var(--muted); margin: 0; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; }
        .foot { margin-top: auto; padding-top: 8px; display: flex; align-items: end; justify-content: space-between; gap: 8px; }
        .price { font-weight: 800; font-size: 1.15rem; color: var(--primary); line-height: 1.1; }
        .price s { display: block; font-size: .78rem; color: var(--muted); font-weight: 600; }
        .ask { width: 40px; height: 40px; border-radius: 50%; display: grid; place-items: center; background: #e8f7ee; color: var(--wa); font-size: 1.15rem; flex-shrink: 0; }

        .empty, .no-results { text-align: center; padding: 50px 20px; color: var(--muted); }
        .empty i, .no-results i { font-size: 2.6rem; color: var(--rose); display: block; margin-bottom: 8px; }

        footer { text-align: center; color: var(--muted); font-size: .85rem; padding: 26px 16px 90px; border-top: 1px solid var(--line); background: #fff; }
        footer b { color: var(--primary); }

        /* Botón flotante de WhatsApp */
        .fab { position: fixed; right: 18px; bottom: 18px; z-index: 30; width: 58px; height: 58px; border-radius: 50%; background: var(--wa); color: #fff; display: grid; place-items: center; font-size: 1.7rem; box-shadow: 0 8px 22px rgba(31,174,91,.45); text-decoration: none; }

        /* Ventanas */
        dialog { border: 0; padding: 0; border-radius: 22px; width: min(560px, calc(100% - 24px)); max-height: calc(100% - 24px); overflow: auto; box-shadow: 0 30px 80px rgba(0,0,0,.3); color: var(--ink); }
        dialog::backdrop { background: rgba(45,27,38,.55); backdrop-filter: blur(2px); }
        .dlg-close { position: absolute; top: 10px; right: 10px; z-index: 2; width: 38px; height: 38px; border-radius: 50%; border: 0; background: rgba(255,255,255,.92); cursor: pointer; font-size: 1.1rem; box-shadow: 0 2px 8px rgba(0,0,0,.12); }
        .dlg-body { padding: 20px 22px 22px; }
        .dlg-body h3 { font: 700 1.5rem 'Playfair Display', Georgia, serif; margin: 0 0 6px; }
        .dlg-body .desc { -webkit-line-clamp: unset; display: block; white-space: pre-line; font-size: .95rem; margin-top: 8px; }
        .dlg-body ul { margin: 10px 0 0; padding-left: 0; list-style: none; }
        .dlg-body li { padding: 6px 0; border-bottom: 1px dashed var(--line); display: flex; gap: 8px; align-items: center; }
        .dlg-body li i { color: var(--primary); }
        .dlg-foot { display: flex; align-items: center; justify-content: space-between; gap: 12px; margin-top: 18px; flex-wrap: wrap; }
        .dlg-foot .price { font-size: 1.5rem; }
        #qr-dialog { width: min(400px, calc(100% - 24px)); text-align: center; }
        #qr-dialog img.qr { width: 240px; height: 240px; margin: 6px auto 10px; border-radius: 16px; border: 1px solid var(--line); padding: 8px; background: #fff; }
        .link-box { display: flex; gap: 6px; background: var(--bg); border: 1px solid var(--line); border-radius: 12px; padding: 6px 6px 6px 12px; align-items: center; margin: 10px 0 14px; }
        .link-box span { flex: 1; font-size: .85rem; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; text-align: left; }
        .link-box button { border: 0; background: var(--primary); color: #fff; border-radius: 9px; padding: 7px 12px; font-weight: 800; cursor: pointer; font-size: .82rem; }
        [hidden] { display: none !important; }

        @media (max-width: 560px) {
            .hero { padding: 30px 0 64px; }
            .grid { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px; }
            .body { padding: 10px 12px 12px; }
            .body h3 { font-size: .95rem; }
            .desc { display: none; }
            .price { font-size: 1rem; }
            .ask { width: 34px; height: 34px; font-size: 1rem; }
            .hero-actions .btn { padding: 10px 16px; font-size: .9rem; }
            .section-head h2 { font-size: 1.35rem; }
        }
        @media (prefers-reduced-motion: reduce) { * { transition: none !important; scroll-behavior: auto !important; } }
    </style>
</head>
<body>

<header class="hero">
    <div class="wrap hero-inner">
        <div class="hero-logo">
            @if($logo_url)
                <img src="{{ $logo_url }}" alt="{{ $company->name }}">
            @else
                <div class="ph">{{ mb_strtoupper(mb_substr($company->name, 0, 1)) }}</div>
            @endif
        </div>
        <h1>{{ $company->name }}</h1>
        <p class="msg">{{ $desc }}</p>
        @if($company->address || $company->phone)
            <div class="contact">
                @if($company->address)<span><i class="bi bi-geo-alt"></i> {{ $company->address }}</span>@endif
                @if($company->phone)<span><i class="bi bi-telephone"></i> {{ $company->phone }}</span>@endif
            </div>
        @endif
        <div class="hero-actions">
            @if($whatsapp)
                <a class="btn btn-wa" href="{{ $waLink('Hola ' . $company->name . ', vi su catálogo y quiero hacer una consulta.') }}" target="_blank" rel="noopener"><i class="bi bi-whatsapp"></i> Escríbenos</a>
            @endif
            @if($total > 0)
                <a class="btn btn-light" href="{{ route('public-catalog.pdf', $settings->catalog_slug) }}"><i class="bi bi-file-earmark-arrow-down"></i> Descargar PDF</a>
            @endif
            <button type="button" class="btn btn-ghost" data-open="qr-dialog"><i class="bi bi-qr-code"></i> Compartir</button>
        </div>
    </div>
</header>

@if($total > 0)
    <div class="bar" id="bar">
        <div class="wrap">
            <div class="bar-card">
                @if(count($sections) > 1)
                    <nav class="tabs" aria-label="Secciones">
                        @foreach($sections as $i => $s)
                            <a class="tab {{ $i === 0 ? 'active' : '' }}" href="#{{ $s['key'] }}" data-tab="{{ $s['key'] }}"><i class="bi {{ $s['icon'] }}"></i> {{ $s['label'] }} <span class="n">{{ $s['count'] }}</span></a>
                        @endforeach
                    </nav>
                @endif
                <label class="search">
                    <i class="bi bi-search"></i>
                    <input type="search" id="q" placeholder="Buscar en el catálogo..." autocomplete="off" aria-label="Buscar">
                    <button type="button" class="clear" id="q-clear" hidden aria-label="Borrar búsqueda"><i class="bi bi-x-lg"></i></button>
                </label>
            </div>
        </div>
    </div>
@endif

<main class="wrap">
    @if($total === 0)
        <div class="empty">
            <i class="bi bi-flower1"></i>
            <h2 style="font-family: 'Playfair Display', serif; color: var(--ink);">Estamos preparando nuestro catálogo</h2>
            <p>Muy pronto verás aquí nuestros servicios y productos.@if($whatsapp) Mientras tanto, escríbenos por WhatsApp.@endif</p>
        </div>
    @endif

    @php $n = 0; @endphp
    @foreach($sections as $s)
        <section class="section" id="{{ $s['key'] }}" data-section>
            <div class="section-head">
                <div class="ico"><i class="bi {{ $s['icon'] }}"></i></div>
                <h2>{{ $s['label'] }}</h2>
            </div>

            @if(count($s['groups']) > 1)
                <div class="chips" role="group" aria-label="Categorías de {{ $s['label'] }}">
                    <button type="button" class="chip active" data-chip="">Todo</button>
                    @foreach($s['groups'] as $gi => $g)
                        <button type="button" class="chip" data-chip="{{ $gi }}">{{ $g['name'] }}</button>
                    @endforeach
                </div>
            @endif

            @foreach($s['groups'] as $gi => $g)
                <div class="group" data-group="{{ $gi }}">
                    @if(count($s['groups']) > 1)<div class="group-title">{{ $g['name'] }}</div>@endif
                    <div class="grid">
                        @foreach($g['items'] as $item)
                            @php
                                $n++;
                                $detail = [
                                    'name' => $item['name'], 'description' => $item['description'], 'price' => $fmt($item['price']),
                                    'list' => $item['list_price'] ? $fmt($item['list_price']) : null, 'image' => $item['image_url'],
                                    'initial' => $item['initial'], 'meta' => $item['meta'], 'metaIcon' => $item['meta_icon'],
                                    'includes' => $item['includes'], 'kind' => $item['kind'], 'soldOut' => $item['sold_out'],
                                    'wa' => $waLink('Hola, quiero información sobre: ' . $item['name']),
                                ];
                            @endphp
                            <article tabindex="0" role="button" class="card {{ $item['sold_out'] ? 'sold-out' : '' }}" data-item='@json($detail)'
                                    data-search="{{ \Illuminate\Support\Str::lower(\Illuminate\Support\Str::ascii($item['name'] . ' ' . $item['description'] . ' ' . $g['name'] . ' ' . implode(' ', $item['includes']))) }}">
                                <div class="pic">
                                    @if($item['image_url'])
                                        <img src="{{ $item['image_url'] }}" alt="{{ $item['name'] }}" loading="{{ $n > 8 ? 'lazy' : 'eager' }}">
                                    @else
                                        <div class="ph">{{ $item['initial'] }}</div>
                                    @endif
                                    @if($item['kind'])<span class="badge">{{ $item['kind'] }}</span>@endif
                                    @if($item['sold_out'])<span class="badge out">Agotado</span>@endif
                                    @if($item['list_price'])<span class="badge save">Ahorras {{ $fmt($item['list_price'] - $item['price']) }}</span>@endif
                                </div>
                                <div class="body">
                                    <h3>{{ $item['name'] }}</h3>
                                    @if($item['meta'])<div class="meta"><i class="bi {{ $item['meta_icon'] }}"></i> {{ $item['meta'] }}</div>@endif
                                    @if($item['description'])<p class="desc">{{ $item['description'] }}</p>
                                    @elseif($item['includes'])<p class="desc">{{ implode(' · ', $item['includes']) }}</p>@endif
                                    <div class="foot">
                                        <div class="price">
                                            @if($item['list_price'])<s>{{ $fmt($item['list_price']) }}</s>@endif
                                            {{ $fmt($item['price']) }}
                                        </div>
                                        @if($whatsapp)<span class="ask" aria-hidden="true"><i class="bi bi-whatsapp"></i></span>@endif
                                    </div>
                                </div>
                            </article>
                        @endforeach
                    </div>
                </div>
            @endforeach
        </section>
    @endforeach

    <div class="no-results" id="no-results" hidden>
        <i class="bi bi-search-heart"></i>
        <p>No encontramos nada con «<b id="q-echo"></b>».@if($whatsapp) Pregúntanos por WhatsApp, con gusto te ayudamos.@endif</p>
    </div>
</main>

<footer>
    {{ $company->name }} · Precios en {{ $currency }}, sujetos a cambios.<br>
    Catálogo creado con <b>Glamora</b>
</footer>

@if($whatsapp)
    <a class="fab" href="{{ $waLink('Hola ' . $company->name . ', vi su catálogo y quiero hacer una consulta.') }}" target="_blank" rel="noopener" aria-label="Escribir por WhatsApp"><i class="bi bi-whatsapp"></i></a>
@endif

{{-- Detalle de un ítem --}}
<dialog id="item-dialog" aria-labelledby="d-name">
    <button type="button" class="dlg-close" data-close aria-label="Cerrar"><i class="bi bi-x-lg"></i></button>
    <div class="pic" id="d-pic"></div>
    <div class="dlg-body">
        <h3 id="d-name"></h3>
        <div class="meta" id="d-meta"></div>
        <p class="desc" id="d-desc"></p>
        <ul id="d-includes"></ul>
        <div class="dlg-foot">
            <div class="price" id="d-price"></div>
            <a class="btn btn-wa" id="d-wa" target="_blank" rel="noopener"><i class="bi bi-whatsapp"></i> Consultar</a>
        </div>
    </div>
</dialog>

{{-- QR y enlace para compartir --}}
<dialog id="qr-dialog" aria-labelledby="qr-title">
    <button type="button" class="dlg-close" data-close aria-label="Cerrar"><i class="bi bi-x-lg"></i></button>
    <div class="dlg-body">
        <h3 id="qr-title">Comparte el catálogo</h3>
        <p class="meta" style="justify-content: center;">Escanea el código con la cámara del celular.</p>
        <img class="qr" src="{{ route('public-catalog.qr', ['slug' => $settings->catalog_slug, 'size' => 480]) }}" alt="Código QR del catálogo" loading="lazy">
        <div class="link-box"><span id="share-url">{{ $url }}</span><button type="button" id="copy-link">Copiar</button></div>
        <div class="hero-actions" style="margin-top: 0;">
            <button type="button" class="btn btn-primary" id="share-btn" hidden><i class="bi bi-share"></i> Compartir</button>
            <a class="btn btn-wa" href="https://wa.me/?text={{ rawurlencode('Mira el catálogo de ' . $company->name . ': ' . $url) }}" target="_blank" rel="noopener"><i class="bi bi-whatsapp"></i> Enviar</a>
            <a class="btn btn-outline" href="{{ route('public-catalog.qr', ['slug' => $settings->catalog_slug, 'size' => 1000, 'download' => 1]) }}"><i class="bi bi-download"></i> QR</a>
        </div>
    </div>
</dialog>

<script>
(function () {
    function $(s, r) { return (r || document).querySelector(s); }
    function $$(s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); }
    function norm(t) { return (t || '').toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, ''); }

    // Ventanas
    function open(d) { if (d.showModal) d.showModal(); else d.setAttribute('open', ''); }
    function close(d) { if (d.close) d.close(); else d.removeAttribute('open'); }
    $$('[data-open]').forEach(function (b) { b.addEventListener('click', function () { open(document.getElementById(b.dataset.open)); }); });
    $$('dialog').forEach(function (d) {
        d.addEventListener('click', function (e) { if (e.target === d || e.target.closest('[data-close]')) close(d); });
    });

    // Detalle
    var dlg = $('#item-dialog');
    $$('.card[data-item]').forEach(function (card) {
        card.addEventListener('keydown', function (e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); card.click(); } });
        card.addEventListener('click', function () {
            var it = JSON.parse(card.dataset.item);
            var pic = $('#d-pic');
            pic.innerHTML = '';
            if (it.image) { var img = document.createElement('img'); img.src = it.image; img.alt = it.name; pic.appendChild(img); }
            else { var ph = document.createElement('div'); ph.className = 'ph'; ph.textContent = it.initial; pic.appendChild(ph); }
            if (it.kind) { var k = document.createElement('span'); k.className = 'badge'; k.textContent = it.kind; pic.appendChild(k); }
            if (it.soldOut) { var o = document.createElement('span'); o.className = 'badge out'; o.textContent = 'Agotado'; pic.appendChild(o); }
            $('#d-name').textContent = it.name;
            var meta = $('#d-meta');
            meta.innerHTML = '';
            if (it.meta) { var i = document.createElement('i'); i.className = 'bi ' + (it.metaIcon || ''); meta.appendChild(i); meta.appendChild(document.createTextNode(' ' + it.meta)); }
            meta.hidden = !it.meta;
            $('#d-desc').textContent = it.description || '';
            $('#d-desc').hidden = !it.description;
            var ul = $('#d-includes');
            ul.innerHTML = '';
            (it.includes || []).forEach(function (x) {
                var li = document.createElement('li');
                li.innerHTML = '<i class="bi bi-check2-circle"></i>';
                li.appendChild(document.createTextNode(x));
                ul.appendChild(li);
            });
            ul.hidden = !(it.includes || []).length;
            var price = $('#d-price');
            price.innerHTML = '';
            if (it.list) { var s = document.createElement('s'); s.textContent = it.list; price.appendChild(s); }
            price.appendChild(document.createTextNode(it.price));
            var wa = $('#d-wa');
            if (it.wa) { wa.href = it.wa; wa.hidden = false; } else { wa.hidden = true; }
            open(dlg);
        });
    });

    // Categorías
    $$('[data-section]').forEach(function (sec) {
        $$('.chip', sec).forEach(function (chip) {
            chip.addEventListener('click', function () {
                $$('.chip', sec).forEach(function (c) { c.classList.toggle('active', c === chip); });
                $$('.group', sec).forEach(function (g) { g.dataset.chipHidden = chip.dataset.chip !== '' && g.dataset.group !== chip.dataset.chip ? '1' : ''; });
                apply();
            });
        });
    });

    // Búsqueda
    var q = $('#q'), clear = $('#q-clear');
    function apply() {
        var term = norm(q ? q.value.trim() : '');
        var any = false;
        $$('[data-section]').forEach(function (sec) {
            var secAny = false;
            $$('.group', sec).forEach(function (g) {
                var gAny = false;
                $$('.card', g).forEach(function (c) {
                    var ok = !term || c.dataset.search.indexOf(term) !== -1;
                    c.hidden = !ok;
                    if (ok) gAny = true;
                });
                // Al buscar se ignora el filtro de categoría.
                g.hidden = !gAny || (!term && g.dataset.chipHidden === '1');
                if (!g.hidden) secAny = true;
            });
            sec.hidden = !secAny;
            if (secAny) any = true;
        });
        $('#no-results').hidden = any || !term;
        if (term) $('#q-echo').textContent = q.value.trim();
        if (clear) clear.hidden = !term;
    }
    if (q) {
        q.addEventListener('input', apply);
        clear.addEventListener('click', function () { q.value = ''; apply(); q.focus(); });
    }

    // Pestaña activa según la sección visible
    var tabs = $$('.tab');
    if (tabs.length && 'IntersectionObserver' in window) {
        var io = new IntersectionObserver(function (entries) {
            entries.forEach(function (e) {
                if (e.isIntersecting) tabs.forEach(function (t) { t.classList.toggle('active', t.dataset.tab === e.target.id); });
            });
        }, { rootMargin: '-140px 0px -60% 0px' });
        $$('[data-section]').forEach(function (s) { io.observe(s); });
    }

    // Barra fija
    var bar = $('#bar');
    if (bar && 'IntersectionObserver' in window) {
        var sentinel = document.createElement('div');
        bar.parentNode.insertBefore(sentinel, bar);
        new IntersectionObserver(function (e) { bar.classList.toggle('stuck', !e[0].isIntersecting); }).observe(sentinel);
    }

    // Compartir
    var url = @json($url);
    $('#copy-link').addEventListener('click', function () {
        var b = this;
        function done() { b.textContent = '¡Copiado!'; setTimeout(function () { b.textContent = 'Copiar'; }, 1800); }
        if (navigator.clipboard) navigator.clipboard.writeText(url).then(done, function () {});
        else { var t = document.createElement('textarea'); t.value = url; document.body.appendChild(t); t.select(); document.execCommand('copy'); t.remove(); done(); }
    });
    if (navigator.share) {
        var sb = $('#share-btn');
        sb.hidden = false;
        sb.addEventListener('click', function () { navigator.share({ title: @json($company->name), text: 'Mira nuestro catálogo', url: url }).catch(function () {}); });
    }
})();
</script>
</body>
</html>
