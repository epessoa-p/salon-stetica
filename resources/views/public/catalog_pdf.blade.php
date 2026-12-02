@php
    $fmt = fn ($v) => $currency . ' ' . number_format((float) $v, 2, ',', '.');
    $desc = $message ?: ($company->description ? \Illuminate\Support\Str::limit(strip_tags($company->description), 220) : 'Conoce nuestros servicios y productos.');
    $p = $colors['primary'];
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<title>Catálogo · {{ $company->name }}</title>
<style>
    @page { margin: 16mm 14mm 18mm 14mm; }
    * { font-family: 'DejaVu Sans', sans-serif; }
    body { color: #2d1b26; font-size: 9.5pt; margin: 0; }

    /* Portada */
    .cover { text-align: center; padding-top: 18mm; }
    .cover.brk { page-break-after: always; }
    .cover .band { background: {{ $p }}; height: 5mm; border-radius: 3mm; margin: 0 30mm 14mm; }
    .cover .logo { width: 42mm; height: 42mm; border-radius: 21mm; border: 2mm solid {{ $colors['soft'] }}; }
    table.logo-ph { width: 42mm; margin: 0 auto; border-collapse: collapse; }
    table.logo-ph td { height: 42mm; border-radius: 21mm; background: {{ $colors['tint'] }}; color: {{ $p }}; font-size: 40pt; font-weight: bold; text-align: center; vertical-align: middle; padding: 0; }
    .cover h1 { font-size: 26pt; color: {{ $p }}; margin: 9mm 0 2mm; }
    .cover .kicker { font-size: 10pt; letter-spacing: 3pt; text-transform: uppercase; color: {{ $colors['rose'] }}; font-weight: bold; }
    .cover .msg { font-size: 11pt; margin: 5mm 25mm 0; line-height: 1.5; }
    .cover .contact { margin-top: 6mm; font-size: 10pt; line-height: 1.7; }
    .qr-box { margin: 12mm auto 0; width: 70mm; border: 0.4mm solid {{ $colors['soft'] }}; border-radius: 5mm; padding: 5mm; }
    .qr-box img { width: 56mm; height: 56mm; }
    .qr-box .t { font-weight: bold; color: {{ $p }}; font-size: 10.5pt; margin-top: 2mm; }
    .qr-box .u { font-size: 8pt; color: #7a6872; margin-top: 1mm; word-wrap: break-word; }

    /* Contenido: las secciones van seguidas; un título nunca queda solo al pie de página */
    .section { margin-top: 7mm; }
    .section.first { margin-top: 0; }
    .keep { page-break-inside: avoid; }
    .section-title { background: {{ $p }}; color: #fff; font-size: 15pt; font-weight: bold; padding: 3mm 5mm; border-radius: 3mm; margin: 0 0 4mm; }
    .group-title { color: {{ $colors['rose'] }}; font-size: 9pt; font-weight: bold; letter-spacing: 1.5pt; text-transform: uppercase; border-bottom: 0.3mm solid #f0e2e9; padding-bottom: 1.5mm; margin: 5mm 0 1mm; }
    table.grid { width: 100%; border-collapse: separate; border-spacing: 0 3mm; page-break-inside: avoid; }
    table.grid td.cell { width: 49%; vertical-align: top; border: 0.3mm solid #f0e2e9; border-radius: 3mm; padding: 2.5mm; background: #fff; }
    table.grid td.gap { width: 2%; }
    table.item { width: 100%; border-collapse: collapse; }
    table.item td { vertical-align: top; padding: 0; }
    .thumb { width: 32mm; height: 24mm; border-radius: 2mm; }
    table.thumb-ph { width: 32mm; border-collapse: collapse; }
    table.thumb-ph td { height: 24mm; border-radius: 2mm; background: {{ $colors['tint'] }}; color: {{ $p }}; text-align: center; vertical-align: middle; font-size: 20pt; font-weight: bold; padding: 0; }
    .info { padding-left: 3mm !important; }
    .name { font-size: 10.5pt; font-weight: bold; line-height: 1.25; }
    .meta { font-size: 8pt; color: #7a6872; margin-top: 0.8mm; }
    .desc { font-size: 8pt; color: #5d4c56; margin-top: 1mm; line-height: 1.35; }
    .incl { font-size: 7.8pt; color: #5d4c56; margin-top: 1mm; }
    .price { font-size: 11.5pt; font-weight: bold; color: {{ $p }}; margin-top: 1.5mm; }
    .list { font-size: 8pt; color: #7a6872; text-decoration: line-through; font-weight: normal; }
    .tag { font-size: 7pt; font-weight: bold; padding: 0.4mm 1.8mm; border-radius: 2mm; }
    .tag-out { background: #3b2a33; color: #fff; }
    .tag-kind { background: {{ $colors['tint'] }}; color: {{ $p }}; }

    /* Pie de cada página */
    .footer { position: fixed; bottom: -11mm; left: 0; right: 0; font-size: 7.5pt; color: #7a6872; border-top: 0.3mm solid #f0e2e9; padding-top: 2mm; }
    .footer .pg:after { content: counter(page); }
</style>
</head>
<body>

<div class="footer">
    <table width="100%"><tr>
        <td>{{ $company->name }} · Precios en {{ $currency }}, sujetos a cambios · {{ $generated->format('d/m/Y') }}</td>
        <td style="text-align: right;">Página <span class="pg"></span></td>
    </tr></table>
</div>

{{-- Portada --}}
<div class="cover {{ $total > 0 ? 'brk' : '' }}">
    <div class="band"></div>
    @if($pdf_logo)
        <img class="logo" src="{{ $pdf_logo }}" alt="">
    @else
        <table class="logo-ph"><tr><td>{{ mb_strtoupper(mb_substr($company->name, 0, 1)) }}</td></tr></table>
    @endif
    <h1>{{ $company->name }}</h1>
    <div class="kicker">Catálogo de servicios y productos</div>
    <div class="msg">{{ $desc }}</div>
    <div class="contact">
        @if($company->address)<div>{{ $company->address }}</div>@endif
        @if($company->phone)<div>Tel.: {{ $company->phone }}</div>@endif
        @if($whatsapp)<div>WhatsApp: +{{ $whatsapp }}</div>@endif
    </div>
    <div class="qr-box">
        <img src="{{ $qr }}" alt="">
        <div class="t">Escanea para ver el catálogo actualizado</div>
        <div class="u">{{ $url }}</div>
    </div>
</div>

@foreach($sections as $si => $s)
    <div class="section {{ $si === 0 ? 'first' : '' }}">
        @foreach($s['groups'] as $gi => $g)
            @foreach(array_chunk($g['items'], 2) as $ri => $pair)
                @if($ri === 0)
                    {{-- El título de la sección y del grupo van pegados a su primera fila. --}}
                    <div class="keep">
                        @if($gi === 0)<div class="section-title">{{ $s['label'] }}</div>@endif
                        @if(count($s['groups']) > 1)<div class="group-title">{{ $g['name'] }}</div>@endif
                @endif
                <table class="grid"><tr>
                    @foreach($pair as $ci => $item)
                        @if($ci === 1)<td class="gap"></td>@endif
                        <td class="cell">
                            <table class="item"><tr>
                                <td style="width: 32mm;">
                                    @if($item['pdf_image'])
                                        <img class="thumb" src="{{ $item['pdf_image'] }}" alt="">
                                    @else
                                        <table class="thumb-ph"><tr><td>{{ $item['initial'] }}</td></tr></table>
                                    @endif
                                </td>
                                <td class="info">
                                    <div class="name">{{ $item['name'] }}</div>
                                    @if($item['kind'] || $item['sold_out'])
                                        <div style="margin-top: 0.8mm;">
                                            @if($item['kind'])<span class="tag tag-kind">{{ $item['kind'] }}</span>@endif
                                            @if($item['sold_out'])<span class="tag tag-out">Agotado</span>@endif
                                        </div>
                                    @endif
                                    @if($item['meta'])<div class="meta">{{ $item['meta'] }}</div>@endif
                                    @if($item['description'])<div class="desc">{{ \Illuminate\Support\Str::limit($item['description'], 150) }}</div>@endif
                                    @if($item['includes'])<div class="incl">Incluye: {{ implode(', ', $item['includes']) }}</div>@endif
                                    <div class="price">
                                        {{ $fmt($item['price']) }}
                                        @if($item['list_price'])&nbsp;<span class="list">{{ $fmt($item['list_price']) }}</span>@endif
                                    </div>
                                </td>
                            </tr></table>
                        </td>
                    @endforeach
                    @if(count($pair) === 1)<td class="gap"></td><td style="width: 49%;"></td>@endif
                </tr></table>
                @if($ri === 0)</div>@endif
            @endforeach
        @endforeach
    </div>
@endforeach

</body>
</html>
