@php
    /** @var \App\Models\GiftCard|null $card  null si no existe o ya no se puede usar */
    $salon = $company?->name ?? 'Glamora';
    $title = 'Gift card de ' . $salon;
    if ($card) {
        $amount = $setting->money($card->amount);
        $balance = $card->balance();
        $desc = implode(' · ', array_filter([
            $amount,
            $card->recipient_name ? 'Para ' . $card->recipient_name : null,
            $card->sender_name ? 'De ' . $card->sender_name : null,
        ]));
    } else {
        $desc = 'Esta gift card ya no está disponible.';
    }
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex, nofollow">
    <meta name="referrer" content="no-referrer">
    <title>{{ $title }}</title>
    <meta name="description" content="{{ $desc }}">
    <meta name="theme-color" content="#A85585">
    <meta property="og:type" content="website">
    <meta property="og:title" content="🎁 {{ $title }}">
    <meta property="og:description" content="{{ $desc }}">
    <meta property="og:url" content="{{ url()->current() }}">
    @if($image)
        <meta property="og:image" content="{{ $image }}">
        <meta property="og:image:secure_url" content="{{ $image }}">
        <meta property="og:image:type" content="image/jpeg">
        <meta property="og:image:width" content="{{ \App\Services\GiftCardImage::WIDTH }}">
        <meta property="og:image:height" content="{{ \App\Services\GiftCardImage::HEIGHT }}">
        <meta property="og:image:alt" content="{{ $title }}">
        <meta name="twitter:card" content="summary_large_image">
    @endif
    <link rel="icon" type="image/png" href="{{ $logoUrl ?: asset('images/brand/favicon.png') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Nunito:wght@400;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
    <style>
        :root { --primary: #A85585; --deep: #6d2f55; --ink: #2d1b26; --muted: #7a6872; --line: #f0e2e9; --bg: #fdf8fa; }
        * { box-sizing: border-box; }
        body { margin: 0; font-family: 'Nunito', system-ui, sans-serif; color: var(--ink); background: var(--bg); }
        .wrap { max-width: 640px; margin: 0 auto; padding: 24px 16px 40px; }
        .brand { display: flex; align-items: center; gap: 12px; margin-bottom: 18px; }
        .brand img { height: 44px; max-width: 140px; object-fit: contain; background: #fff; border-radius: 10px; padding: 4px 6px; box-shadow: 0 1px 4px rgba(0,0,0,.08); }
        .brand b { font-size: 1.15rem; font-weight: 800; }
        .card-img { display: block; width: 100%; height: auto; border-radius: 18px; box-shadow: 0 10px 30px rgba(109,47,85,.25); }
        .panel { background: #fff; border: 1px solid var(--line); border-radius: 18px; padding: 18px; margin-top: 18px; }
        .row { display: flex; justify-content: space-between; align-items: baseline; gap: 12px; padding: 8px 0; border-bottom: 1px dashed var(--line); }
        .row:last-child { border-bottom: 0; }
        .row span { color: var(--muted); }
        .row strong { font-weight: 800; text-align: right; }
        .balance { color: var(--primary); font-size: 1.35rem; }
        .code { font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; letter-spacing: .04em; }
        .copy { border: 1px solid var(--primary); color: var(--primary); background: #fff; border-radius: 999px; padding: 4px 12px; font: inherit; font-size: .85rem; font-weight: 700; cursor: pointer; margin-left: 8px; }
        .copy:active { background: var(--primary); color: #fff; }
        .how { display: flex; gap: 12px; align-items: flex-start; color: var(--ink); }
        .how i { color: var(--primary); font-size: 1.4rem; line-height: 1; }
        .how p { margin: 0; }
        .contact { margin-top: 10px; color: var(--muted); font-size: .95rem; }
        .contact div { margin-top: 4px; }
        .contact a { color: var(--primary); text-decoration: none; font-weight: 700; }
        .off { text-align: center; padding: 40px 18px; }
        .off i { font-size: 3rem; color: var(--primary); }
        .off h1 { font-size: 1.4rem; margin: 12px 0 6px; }
        .off p { color: var(--muted); margin: 0; }
        footer { text-align: center; color: var(--muted); font-size: .8rem; margin-top: 28px; }
    </style>
</head>
<body>
<main class="wrap">
    <div class="brand">
        @if($logoUrl)<img src="{{ $logoUrl }}" alt="">@endif
        <b>{{ $salon }}</b>
    </div>

    @if($card)
        @if($image)
        <img class="card-img" src="{{ $image }}" width="{{ \App\Services\GiftCardImage::WIDTH }}" height="{{ \App\Services\GiftCardImage::HEIGHT }}" alt="{{ $title }}">
        @endif

        <div class="panel">
            <div class="row"><span>Saldo disponible</span><strong class="balance">{{ $setting->money($balance) }}</strong></div>
            @if($balance < (float) $card->amount)
                <div class="row"><span>Monto inicial</span><strong>{{ $amount }}</strong></div>
            @endif
            <div class="row">
                <span>Código</span>
                <strong><span class="code" id="gc-code">{{ $card->code }}</span><button type="button" class="copy" id="gc-copy">Copiar</button></strong>
            </div>
            <div class="row"><span>Vencimiento</span><strong>{{ $card->expires_on ? 'Válida hasta el ' . $card->expires_on->format('d/m/Y') : 'Sin vencimiento' }}</strong></div>
        </div>

        <div class="panel">
            <div class="how">
                <i class="bi bi-gift"></i>
                <div>
                    <p><strong>¿Cómo se usa?</strong> Muestra el código o el QR al pagar en {{ $salon }}. Puedes usarla en una o varias visitas hasta agotar el saldo.</p>
                    @if($company->address || $company->phone)
                        <div class="contact">
                            @if($company->address)<div><i class="bi bi-geo-alt"></i> {{ $company->address }}</div>@endif
                            @if($company->phone)<div><i class="bi bi-telephone"></i> <a href="tel:{{ preg_replace('/[^\d+]/', '', $company->phone) }}">{{ $company->phone }}</a></div>@endif
                        </div>
                    @endif
                </div>
            </div>
        </div>
    @else
        <div class="panel off">
            <i class="bi bi-gift"></i>
            <h1>Esta gift card ya no está disponible</h1>
            <p>Puede que ya se haya usado todo su saldo, que haya vencido o que se haya anulado.@if($company) Consulta en {{ $salon }}.@endif</p>
        </div>
    @endif

    <footer>Gift card emitida con Glamora</footer>
</main>
@if($card)
<script>
    document.getElementById('gc-copy').addEventListener('click', function () {
        var btn = this, code = document.getElementById('gc-code').textContent;
        var done = function () { btn.textContent = '¡Copiado!'; setTimeout(function () { btn.textContent = 'Copiar'; }, 1800); };
        if (navigator.clipboard) { navigator.clipboard.writeText(code).then(done); } else { done(); }
    });
</script>
@endif
</body>
</html>
