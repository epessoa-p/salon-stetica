@php
    /** Hoja A4 con 10 tarjetas (85×54 mm, tamaño tarjeta de crédito) para recortar. */
    $logo = $company->logo && \Illuminate\Support\Facades\Storage::disk('public')->exists($company->logo) ? asset('storage/' . $company->logo) : null;
    $amount = $setting->money($batch->amount);
    $pages = $cards->chunk(10);
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Lote {{ $batch->name }} · {{ $company->name }}</title>
    <style>
        @page { size: A4 portrait; margin: 6mm; }
        * { box-sizing: border-box; }
        body { margin: 0; font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; background: #f4eef2; color: #1f2937; }
        .bar { position: sticky; top: 0; z-index: 2; background: #fff; border-bottom: 1px solid #eee; padding: 12px 16px; display: flex; gap: 10px; align-items: center; justify-content: center; flex-wrap: wrap; }
        .bar button, .bar a { border: 0; border-radius: 10px; padding: 10px 18px; font-size: 15px; font-weight: 600; cursor: pointer; text-decoration: none; }
        .bar .primary { background: #A85585; color: #fff; }
        .bar .light { background: #fff; color: #374151; border: 1px solid #e5e7eb; }
        .bar .tip { flex-basis: 100%; text-align: center; font-size: 13px; color: #6b7280; }

        .page { width: 198mm; height: 285mm; margin: 16px auto; background: #fff; padding: 0; display: grid; grid-template-columns: 85mm 85mm; grid-auto-rows: 54mm; gap: 3mm; justify-content: center; align-content: start; box-shadow: 0 4px 18px rgba(0,0,0,.08); }

        .gc { position: relative; overflow: hidden; width: 85mm; height: 54mm; border-radius: 3mm; color: #fff; display: grid; grid-template-columns: 1fr 23mm; gap: 2mm; padding: 3.6mm 3.6mm 3.2mm 4mm;
              background: radial-gradient(circle at 90% 8%, rgba(255,255,255,.28), transparent 40%), linear-gradient(135deg, #A85585, #6d2f55);
              outline: .2mm dashed #b9a3b0; outline-offset: .9mm; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        .gc::before { content: ''; position: absolute; left: -16mm; bottom: -20mm; width: 44mm; height: 44mm; border-radius: 50%; background: rgba(255,255,255,.07); }
        .main { position: relative; display: flex; flex-direction: column; min-width: 0; }
        .brand { display: flex; align-items: center; gap: 1.6mm; font-weight: 800; font-size: 2.9mm; line-height: 1.1; min-width: 0; }
        .brand img { height: 6.5mm; max-width: 18mm; object-fit: contain; background: #fff; border-radius: 1.2mm; padding: .5mm .8mm; flex: none; }
        .brand span { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .tag { display: inline-block; margin-top: 1.6mm; font-size: 1.9mm; font-weight: 700; text-transform: uppercase; letter-spacing: .14em; background: rgba(255,255,255,.2); padding: .5mm 1.8mm; border-radius: 99px; width: max-content; }
        .amount { font-size: 8.4mm; font-weight: 800; line-height: 1; margin-top: 1.4mm; white-space: nowrap; }
        .line { display: flex; align-items: flex-end; gap: 1.2mm; font-size: 2.5mm; margin-top: 2.2mm; }
        .line b { font-weight: 600; opacity: .95; }
        .line i { flex: 1; border-bottom: .25mm solid rgba(255,255,255,.75); height: 3mm; font-style: normal; font-size: 2.6mm; font-weight: 700; white-space: nowrap; overflow: hidden; }
        .foot { margin-top: auto; font-size: 1.95mm; opacity: .92; }
        .side { position: relative; display: flex; flex-direction: column; align-items: center; justify-content: flex-end; gap: 1.3mm; }
        .qr { width: 21mm; height: 21mm; background: #fff; border-radius: 1.6mm; padding: 1mm; }
        .qr img { width: 100%; height: 100%; display: block; image-rendering: pixelated; }
        .code { font-family: ui-monospace, Consolas, monospace; font-weight: 800; font-size: 2.35mm; letter-spacing: .03em; white-space: nowrap; }
        .empty { text-align: center; color: #6b7280; padding: 60px 20px; }

        @media print {
            body { background: #fff; }
            .bar { display: none; }
            .page { margin: 0 auto; box-shadow: none; break-after: page; page-break-after: always; }
            .page:last-child { break-after: auto; page-break-after: auto; }
        }
    </style>
</head>
<body>
<div class="bar">
    @if($cards->isNotEmpty())<button type="button" class="primary" onclick="window.print()">Imprimir {{ $cards->count() }} {{ $cards->count() === 1 ? 'tarjeta' : 'tarjetas' }} ({{ $pages->count() }} {{ $pages->count() === 1 ? 'hoja' : 'hojas' }})</button>@endif
    <a class="light" href="{{ route('gift-cards.batches.index') }}">Volver</a>
    <span class="tip">Lote «{{ $batch->name }}»{{ $onlyPending ? ' · solo las que faltan vender' : ' · todas' }}. Al imprimir: papel A4, escala 100 % (sin «ajustar a la página») y con «Gráficos de fondo» activado. Recorta por la línea punteada.</span>
</div>

@forelse($pages as $page)
    <div class="page">
        @foreach($page as $card)
            <div class="gc">
                <div class="main">
                    <div class="brand">
                        @if($logo)<img src="{{ $logo }}" alt="">@endif
                        <span>{{ $company->name }}</span>
                    </div>
                    <span class="tag">Gift card</span>
                    <div class="amount">{{ $amount }}</div>
                    <div class="line"><b>Para:</b><i>{{ $card->recipient_name }}</i></div>
                    <div class="line"><b>De:</b><i>{{ $card->sender_name }}</i></div>
                    <div class="foot">{{ $card->validityText() }}</div>
                </div>
                <div class="side">
                    <div class="qr"><img src="{{ $qr($card) }}" alt="Código {{ $card->code }}"></div>
                    <span class="code">{{ $card->code }}</span>
                </div>
            </div>
        @endforeach
    </div>
@empty
    <p class="empty">No quedan tarjetas sin activar en este lote. Para imprimir todas, usa «Imprimir todas» en la lista de lotes.</p>
@endforelse
</body>
</html>
