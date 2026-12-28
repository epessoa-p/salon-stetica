<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Gift card {{ $card->code }} · {{ $company->name }}</title>
    <style>
        @page { size: A4 portrait; margin: 14mm; }
        * { box-sizing: border-box; }
        body { margin: 0; font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; background: #f4eef2; color: #1f2937; }
        .sheet { max-width: 180mm; margin: 24px auto; }
        .actions { display: flex; gap: 8px; justify-content: center; margin-bottom: 16px; }
        .actions button, .actions a { border: 0; border-radius: 10px; padding: 10px 18px; font-size: 15px; font-weight: 600; cursor: pointer; text-decoration: none; }
        .actions .primary { background: #A85585; color: #fff; }
        .actions .light { background: #fff; color: #374151; border: 1px solid #e5e7eb; }

        .gift { position: relative; overflow: hidden; width: 170mm; height: 96mm; margin: 0 auto; border-radius: 6mm; color: #fff; display: grid; grid-template-columns: 1fr 40mm; gap: 6mm; padding: 9mm 10mm;
                background: radial-gradient(circle at 88% 10%, rgba(255,255,255,.28), transparent 38%), linear-gradient(135deg, #A85585, #6d2f55);
                box-shadow: 0 14px 34px rgba(168, 85, 133, .35); -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        .gift::before { content: ''; position: absolute; left: -30mm; bottom: -34mm; width: 80mm; height: 80mm; border-radius: 50%; background: rgba(255,255,255,.07); }
        .main { position: relative; display: flex; flex-direction: column; min-width: 0; }
        .brand { display: flex; align-items: center; gap: 3mm; font-weight: 800; font-size: 5mm; }
        .brand img { height: 12mm; max-width: 34mm; object-fit: contain; background: #fff; border-radius: 2.5mm; padding: 1mm 1.5mm; }
        .tag { display: inline-block; margin-top: 4mm; font-size: 3mm; text-transform: uppercase; letter-spacing: .12em; background: rgba(255,255,255,.18); padding: 1mm 3mm; border-radius: 99px; width: max-content; }
        .amount { font-size: 15mm; font-weight: 800; line-height: 1; margin-top: 3mm; }
        .names { margin-top: 3mm; font-size: 4.2mm; line-height: 1.4; }
        .msg { margin-top: 2mm; font-style: italic; font-size: 3.8mm; opacity: .92; overflow: hidden; max-height: 11mm; }
        .foot { margin-top: auto; font-size: 3.2mm; opacity: .9; }
        .side { position: relative; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 2.5mm; }
        .qr { width: 36mm; height: 36mm; background: #fff; border-radius: 3mm; padding: 2mm; }
        .qr img { width: 100%; height: 100%; display: block; image-rendering: pixelated; }
        .code { font-family: ui-monospace, Consolas, monospace; font-weight: 800; font-size: 4.4mm; letter-spacing: .06em; background: rgba(255,255,255,.16); padding: 1.2mm 2.5mm; border-radius: 2mm; white-space: nowrap; }
        .how { max-width: 170mm; margin: 6mm auto 0; font-size: 3.4mm; color: #6b7280; text-align: center; }

        @media print {
            body { background: #fff; }
            .sheet { margin: 0 auto; }
            .actions { display: none; }
            .gift { box-shadow: none; }
        }
    </style>
</head>
<body>
<div class="sheet">
    <div class="actions">
        <button type="button" class="primary" onclick="window.print()">Imprimir</button>
        <a class="light" href="{{ route('gift-cards.show', $card) }}">Volver</a>
    </div>

    <div class="gift">
        <div class="main">
            <div class="brand">
                @if($company->logo && \Illuminate\Support\Facades\Storage::disk('public')->exists($company->logo))
                    <img src="{{ asset('storage/' . $company->logo) }}" alt="">
                @endif
                <span>{{ $company->name }}</span>
            </div>
            <span class="tag">Gift card</span>
            <div class="amount">{{ $setting->money($card->amount) }}</div>
            <div class="names">
                @if($card->recipient_name)<div>Para: <strong>{{ $card->recipient_name }}</strong></div>@endif
                @if($card->sender_name)<div>De: <strong>{{ $card->sender_name }}</strong></div>@endif
            </div>
            @if($card->message)<div class="msg">“{{ $card->message }}”</div>@endif
            <div class="foot">{{ $card->validityText() }}</div>
        </div>
        <div class="side">
            <div class="qr"><img src="{{ $qr }}" alt="Código {{ $card->code }}"></div>
            <span class="code">{{ $card->code }}</span>
        </div>
    </div>

    <p class="how">Presenta esta tarjeta o su código al pagar en {{ $company->name }}. Puedes usar el saldo en una o varias visitas.</p>
</div>
</body>
</html>
