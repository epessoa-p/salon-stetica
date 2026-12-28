<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title', 'Glamora')</title>
    {{-- Menú lateral plegado (barra de íconos): se aplica antes de pintar para que no parpadee. --}}
    <script>try { if (localStorage.getItem('navCollapsed') === '1') document.documentElement.classList.add('sidebar-collapsed'); } catch (e) {}</script>
    <link rel="icon" type="image/png" href="{{ asset('images/brand/favicon.png') }}">
    @include('layouts.partials.pwa')
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/tom-select@2.3.1/dist/css/tom-select.bootstrap5.min.css">
    <style>
        :root {
            --primary-color: #0d6efd;
            --secondary-color: #6c757d;
            --success-color: #198754;
            --danger-color: #dc3545;
        }

        /* Escala base del sistema: 14px en lugar de los 16px del navegador.
           Todo lo que Bootstrap define en rem se reduce proporcionalmente. */
        html {
            font-size: 14px;
        }

        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background-color: #f5f7fa;
        }

        .navbar {
            background: linear-gradient(135deg, var(--primary-color), #0a58ca);
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
        }

        .navbar-brand {
            font-weight: 700;
            font-size: 1.3rem;
            letter-spacing: 0.5px;
        }

        .sidebar {
            background: #fff;
            box-shadow: 2px 0 8px rgba(0,0,0,0.1);
            min-height: 100vh;
            padding-top: 20px;
        }

        .sidebar .nav-link {
            color: #495057;
            padding: 12px 20px;
            margin: 5px 10px;
            border-radius: 6px;
            transition: all 0.3s ease;
            border-left: 3px solid transparent;
        }

        .sidebar .nav-link:hover,
        .sidebar .nav-link.active {
            background-color: #f0f0f0;
            color: var(--primary-color);
            border-left-color: var(--primary-color);
        }

        .sidebar .nav-link i {
            margin-right: 10px;
            width: 20px;
            text-align: center;
        }

        .main-content {
            padding: 30px;
        }

        .card {
            border: none;
            border-radius: 8px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.08);
            margin-bottom: 20px;
        }

        .card-header {
            background: linear-gradient(135deg, var(--primary-color), #0a58ca);
            color: white;
            border: none;
            border-radius: 8px 8px 0 0;
            padding: 20px;
        }

        .btn-primary {
            background: linear-gradient(135deg, var(--primary-color), #0a58ca);
            border: none;
        }

        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(13, 110, 253, 0.4);
        }

        .stat-card {
            background: white;
            border-radius: 8px;
            padding: 20px;
            text-align: center;
            box-shadow: 0 2px 8px rgba(0,0,0,0.08);
            margin-bottom: 20px;
        }

        .stat-card .number {
            font-size: 1.75rem;
            font-weight: 700;
            color: var(--primary-color);
        }

        .stat-card .label {
            color: #6c757d;
            font-size: 0.9rem;
            margin-top: 10px;
        }

        .alert {
            border: none;
            border-radius: 6px;
        }

        .modal-content {
            border: none;
            border-radius: 8px;
        }

        table {
            border-collapse: collapse;
        }

        table thead {
            background-color: #f8f9fa;
            border-bottom: 2px solid #dee2e6;
        }

        table tbody tr:hover {
            background-color: #f8f9fa;
        }

        .badge {
            padding: 3px 8px;
            border-radius: 20px;
            font-size: 0.72rem;
            font-weight: 600;
        }

        /* ───────────────────────────────────────────────────────────────
           Escala compacta
           Ajusta lo que no se reduce solo al bajar la base a 14px: valores
           en px fijos y espaciados escritos en el HTML de las vistas.
           ─────────────────────────────────────────────────────────────── */

        /* Títulos de página (los usan ~69 vistas con <h1>) */
        .app-main h1 {
            font-size: 1.5rem;
            font-weight: 700;
            margin-bottom: 0.15rem;
        }

        .app-main h1 .bi {
            font-size: 1.25rem;
        }

        .app-main h1 + p {
            font-size: 0.85rem;
        }

        .app-main h2 { font-size: 1.3rem; }
        .app-main h3 { font-size: 1.15rem; }

        /* Tablas: filas más bajas y encabezado discreto.
           Se ajustan las variables de Bootstrap para no romper .table-sm. */
        .table {
            --bs-table-cell-padding-y: 0.4rem;
            --bs-table-cell-padding-x: 0.6rem;
            font-size: 0.875rem;
        }

        .table-sm {
            --bs-table-cell-padding-y: 0.25rem;
            --bs-table-cell-padding-x: 0.4rem;
        }

        .table thead th {
            font-size: 0.78rem;
            text-transform: uppercase;
            letter-spacing: 0.02em;
            white-space: nowrap;
        }

        /* Botones */
        .btn {
            font-size: 0.875rem;
            padding: 0.35rem 0.7rem;
            border-radius: 6px;
        }

        .btn-sm {
            font-size: 0.78rem;
            padding: 0.2rem 0.45rem;
        }

        .btn-lg {
            font-size: 0.95rem;
            padding: 0.5rem 1rem;
        }

        /* Formularios */
        .form-control,
        .form-select {
            font-size: 0.875rem;
            padding: 0.35rem 0.6rem;
        }

        .form-control-sm,
        .form-select-sm {
            font-size: 0.8rem;
            padding: 0.2rem 0.45rem;
        }

        .form-label {
            font-size: 0.82rem;
            margin-bottom: 0.25rem;
        }

        /* Tarjetas: varias vistas traen p-4 escrito en el HTML */
        .card {
            margin-bottom: 1rem;
            box-shadow: 0 1px 4px rgba(0, 0, 0, 0.06);
        }

        .card-body {
            padding: 1rem;
        }

        .card-body.p-4 {
            padding: 1rem !important;
        }

        .card-header {
            padding: 0.75rem 1rem;
        }

        .alert {
            padding: 0.6rem 0.9rem;
            font-size: 0.875rem;
        }

        .nav-tabs .nav-link {
            font-size: 0.875rem;
            padding: 0.4rem 0.8rem;
        }

        @media (max-width: 768px) {
            .sidebar {
                display: none;
            }

            .main-content {
                padding: 15px;
            }
        }

        /* Entradas de texto en mayúsculas (excepto correos, contraseñas, etc.) */
        input[type="text"]:not(.no-uppercase),
        input[type="search"]:not(.no-uppercase),
        textarea:not(.no-uppercase) {
            text-transform: uppercase;
        }
        /* Selects con búsqueda (Tom Select) con los colores de Glamora. */
        .ts-wrapper.form-select { padding: 0; }
        .ts-wrapper .ts-control { border-radius: .375rem; min-height: 38px; }
        .ts-wrapper.focus .ts-control { border-color: #d6a3c1; box-shadow: 0 0 0 .2rem rgba(168,85,133,.18); }
        .ts-wrapper.is-invalid .ts-control { border-color: #dc3545; }
        /* data-create-later: lo nuevo se crea al guardar el formulario. */
        .gl-later-note { color: #6b7280; }
        .gl-later-note.is-pending { color: #A85585; font-weight: 600; }
        .gl-later-badge { margin-left: .35rem; background: #faf0f6; color: #A85585; border: 1px solid #ecd7e3; font-weight: 600; font-size: .7rem; }
        /* Cita «En atención» (Appointment::STATUSES) y su cobro. */
        .bg-attending { background-color: #8b5cf6 !important; color: #fff !important; }
        .alert-attending { background: #f5f3ff; border-color: #ddd6fe; color: #5b21b6; }
        .appt-paid { color: #047857; font-weight: 600; text-decoration: none; }
        .appt-unpaid { color: #b45309; font-weight: 600; }
        .btn-attend { background: #f5f3ff; border: 1px solid #8b5cf6; color: #6d28d9; }
        .btn-attend:hover, .btn-attend:focus { background: #8b5cf6; border-color: #8b5cf6; color: #fff; }
        .ts-wrapper.form-select-sm .ts-control { min-height: 31px; font-size: .875rem; }
        .ts-dropdown { border-color: #ecd7e3; border-radius: .5rem; box-shadow: 0 8px 24px rgba(0,0,0,.12); z-index: 1080; }
        .ts-dropdown .active { background: #faf0f6; color: #7d3a62; }
        .ts-dropdown .selected { background: #A85585; color: #fff; }
        .ts-dropdown .selected .ts-sub { color: rgba(255,255,255,.8); }
        .ts-dropdown .ts-sub { font-size: .78rem; color: #6b7280; }
        .ts-dropdown .create { color: #A85585; font-weight: 600; }
        .ts-dropdown .no-results, .ts-dropdown .ts-loading { padding: .5rem .75rem; color: #6b7280; font-size: .875rem; }
        /* Caja de alta rápida. */
        .gl-quick { border: 1px dashed #d6a3c1; background: #fdf8fb; border-radius: .6rem; padding: .75rem; margin-top: .5rem; }
        .gl-quick-title { font-size: .85rem; font-weight: 600; color: #A85585; margin-bottom: .5rem; }
        .gl-quick-link { font-size: .8rem; text-decoration: none; color: #A85585; }
        .gl-toast { position: fixed; right: 1rem; bottom: 1rem; z-index: 2000; background: #1f2937; color: #fff; padding: .6rem 1rem; border-radius: .6rem;
                    box-shadow: 0 6px 20px rgba(0,0,0,.2); opacity: 0; transform: translateY(10px); transition: all .25s; font-size: .9rem; }
        .gl-toast.show { opacity: 1; transform: none; }
        .gl-toast-ok i { color: #34d399; } .gl-toast-error i { color: #f87171; }
    </style>
    @stack('styles')
</head>
<body>
    @yield('content')

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/tom-select@2.3.1/dist/js/tom-select.complete.min.js"></script>
    <script src="{{ asset('js/glamora-select.js') }}?v={{ @filemtime(public_path('js/glamora-select.js')) }}"></script>

    <script>
        // Convierte a MAYÚSCULAS los campos de texto al escribir.
        // Se excluyen: correos, contraseñas, URLs y cualquier campo con la clase .no-uppercase.
        (function () {
            var SELECTOR = 'input[type="text"]:not(.no-uppercase), input[type="search"]:not(.no-uppercase), textarea:not(.no-uppercase)';
            var EXCLUDE_NAME = /mail|pass|url|slug|token|link|http/i;

            document.addEventListener('input', function (e) {
                var el = e.target;
                if (!el.matches || !el.matches(SELECTOR)) return;
                if (EXCLUDE_NAME.test(el.name || '') || EXCLUDE_NAME.test(el.id || '')) return;

                var upper = el.value.toLocaleUpperCase();
                if (upper === el.value) return;

                var start = el.selectionStart;
                var end = el.selectionEnd;
                el.value = upper;
                try { el.setSelectionRange(start, end); } catch (err) {}
            }, true);
        })();
    </script>

    {{-- «Tomar foto» en todo campo de imagen con data-camera. --}}
    <script src="{{ asset('js/camera.js') }}?v={{ @filemtime(public_path('js/camera.js')) }}"></script>
    @stack('scripts')
</body>
</html>
