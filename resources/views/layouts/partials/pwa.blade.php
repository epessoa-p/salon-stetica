{{-- Glamora como app instalable (PWA): manifest, íconos y public/js/pwa.js. --}}
<link rel="manifest" href="{{ asset('manifest.webmanifest') }}">
<meta name="theme-color" content="#A85585">
<link rel="apple-touch-icon" href="{{ asset('images/brand/pwa/apple-touch-icon-180.png') }}">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-title" content="Glamora">
<meta name="apple-mobile-web-app-status-bar-style" content="default">
<script src="{{ asset('js/pwa.js') }}?v={{ @filemtime(public_path('js/pwa.js')) }}" defer></script>
