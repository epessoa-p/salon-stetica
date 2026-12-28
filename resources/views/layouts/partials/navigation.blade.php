@php
    $u = auth()->user();
    $co = $u->getCurrentCompany();
    $navPrefix = $navPrefix ?? 'main';

    // Definición del menú por secciones (data-driven).
    // Cada ítem: label, icon, built (bool). Si built=true: route + pattern (+ visible opcional).
    // Los built=false se muestran deshabilitados con badge "Próx.".
    $sections = [
        [
            // Principal: para todos (sin permiso). «Mi asistencia» solo para quien tiene ficha de personal.
            'label' => 'Principal',
            'icon'  => 'bi-grid-1x2-fill',
            'color' => '#2563eb',
            'items' => [
                ['label' => 'Dashboard',      'icon' => 'bi-house',             'built' => true, 'route' => 'dashboard',       'pattern' => 'dashboard',       'visible' => true],
                ['label' => 'Mi asistencia',  'icon' => 'bi-person-check',      'built' => true, 'route' => 'attendance.mine', 'pattern' => 'attendance.mine',
                    'visible' => $co && \App\Models\Personal::where('company_id', $co->id)->where('user_id', $u->id)->exists()],
                ['label' => 'Manual de uso',  'icon' => 'bi-journal-bookmark',  'built' => true, 'route' => 'manual.index',    'pattern' => 'manual.*',        'visible' => true],
            ],
        ],
        [
            'label' => 'Clientes',
            'icon'  => 'bi-people-fill',
            'color' => '#ec4899',
            'items' => [
                ['label' => 'Clientes',    'icon' => 'bi-person-lines-fill', 'built' => true, 'route' => 'clients.index', 'pattern' => 'clients.*'],
                ['label' => 'Membresías',  'icon' => 'bi-award',             'built' => true, 'route' => 'memberships.index', 'pattern' => 'memberships.*', 'feature' => 'loyalty'],
                ['label' => 'Fidelización','icon' => 'bi-stars',             'built' => true, 'route' => 'loyalty.index',     'pattern' => 'loyalty.*',     'feature' => 'loyalty'],
            ],
        ],
        [
            'label' => 'Agenda',
            'icon'  => 'bi-calendar3',
            'color' => '#6366f1',
            'items' => [
                ['label' => 'Calendario',    'icon' => 'bi-calendar-week',  'built' => true, 'route' => 'appointments.calendar', 'pattern' => 'appointments.calendar'],
                ['label' => 'Citas',         'icon' => 'bi-calendar-check', 'built' => true, 'route' => 'appointments.index',    'pattern' => 'appointments.index'],
                ['label' => 'Recordatorios', 'icon' => 'bi-bell',           'built' => true, 'route' => 'reminders.index', 'pattern' => 'reminders.*'],
            ],
        ],
        [
            'label' => 'Servicios',
            'icon'  => 'bi-scissors',
            'color' => '#a855f7',
            'items' => [
                ['label' => 'Servicios',        'icon' => 'bi-scissors',   'built' => true, 'route' => 'services.index',           'pattern' => 'services.*'],
                ['label' => 'Categorías',       'icon' => 'bi-tags',       'built' => true, 'route' => 'service-categories.index', 'pattern' => 'service-categories.*'],
                ['label' => 'Combos y Paquetes','icon' => 'bi-collection', 'built' => true, 'route' => 'combos.index', 'pattern' => ['combos.*', 'packages.*']],
                ['label' => 'Catálogo en línea','icon' => 'bi-qr-code', 'built' => true, 'route' => 'catalog-settings.index', 'pattern' => 'catalog-settings.*',
                 'visible' => $u->is_super_admin || ($co && $u->hasPermissionInCompany('services.view', $co))],
            ],
        ],
        [
            'label' => 'Ventas',
            'icon'  => 'bi-cart3',
            'color' => '#14b8a6',
            'items' => [
                ['label' => 'Punto de Venta', 'icon' => 'bi-upc-scan',           'built' => true, 'route' => 'sales.pos',   'pattern' => 'sales.pos'],
                ['label' => 'Ventas',         'icon' => 'bi-receipt',            'built' => true, 'route' => 'sales.index', 'pattern' => 'sales.index'],
                ['label' => 'Cotizaciones',   'icon' => 'bi-file-earmark-text',  'built' => true, 'route' => 'quotes.index',  'pattern' => 'quotes.*'],
                ['label' => 'Devoluciones',   'icon' => 'bi-arrow-return-left',  'built' => true, 'route' => 'returns.index', 'pattern' => 'returns.*'],
                ['label' => 'Gift cards',     'icon' => 'bi-gift',               'built' => true, 'route' => 'gift-cards.index', 'pattern' => 'gift-cards.*'],
                // Solo para salones que cobran en varias monedas.
                ['label' => 'Tipos de cambio', 'icon' => 'bi-currency-exchange', 'built' => true, 'route' => 'exchange-rates.index', 'pattern' => 'exchange-rates.*',
                 'visible' => $co && \App\Models\CompanySetting::current($co->id)->isMultiCurrency() && ($u->is_super_admin || $u->hasPermissionInCompany('exchange_rates.edit', $co))],
            ],
        ],
        [
            'label' => 'Comisiones',
            'icon'  => 'bi-percent',
            'color' => '#0ea5a4',
            'items' => [
                ['label' => 'Comisiones',     'icon' => 'bi-percent',         'built' => true, 'route' => 'commissions.index',            'pattern' => 'commissions.index'],
                ['label' => 'Liquidaciones',  'icon' => 'bi-journal-check',   'built' => true, 'route' => 'commission-settlements.index', 'pattern' => 'commission-settlements.*'],
                ['label' => 'Reglas',         'icon' => 'bi-sliders',         'built' => true, 'route' => 'commission-rules.index',       'pattern' => 'commission-rules.*'],
                // Vista propia: solo para quien tiene ficha de personal en la empresa, sin permisos.
                ['label' => 'Mis comisiones', 'icon' => 'bi-wallet2',         'built' => true, 'route' => 'commissions.mine',             'pattern' => 'commissions.mine',
                 'visible' => $co && \App\Models\Personal::where('company_id', $co->id)->where('user_id', $u->id)->exists()],
            ],
        ],
        [
            'label' => 'Inventario',
            'icon'  => 'bi-box-seam',
            'color' => '#f59e0b',
            'items' => [
                ['label' => 'Productos',   'icon' => 'bi-box',      'built' => true, 'route' => 'products.index',           'pattern' => 'products.*'],
                ['label' => 'Categorías',  'icon' => 'bi-tags',     'built' => true, 'route' => 'product-categories.index', 'pattern' => 'product-categories.*'],
                ['label' => 'Marcas',      'icon' => 'bi-bookmark', 'built' => true, 'route' => 'brands.index',             'pattern' => 'brands.*'],
                ['label' => 'Existencias', 'icon' => 'bi-boxes',    'built' => true, 'route' => 'stock.index',              'pattern' => 'stock.*'],
                ['label' => 'Traspasos',   'icon' => 'bi-arrow-left-right', 'built' => true, 'route' => 'stock-transfers.index', 'pattern' => 'stock-transfers.*',
                 // Usa los permisos de existencias (stock.view).
                 'visible' => $u->is_super_admin || ($co && $u->hasPermissionInCompany('stock.view', $co))],
            ],
        ],
        [
            'label' => 'Compras',
            'icon'  => 'bi-truck',
            'color' => '#f97316',
            'items' => [
                ['label' => 'Proveedores',  'icon' => 'bi-building',          'built' => true, 'route' => 'suppliers.index',            'pattern' => 'suppliers.*'],
                ['label' => 'Órdenes',      'icon' => 'bi-file-earmark-plus', 'built' => true, 'route' => 'purchase-orders.index',      'pattern' => 'purchase-orders.index'],
                ['label' => 'Recepciones',  'icon' => 'bi-box-arrow-in-down', 'built' => true, 'route' => 'purchase-orders.receptions', 'pattern' => 'purchase-orders.receptions'],
                ['label' => 'Devoluciones', 'icon' => 'bi-arrow-return-left', 'built' => true, 'route' => 'purchase-returns.index', 'pattern' => 'purchase-returns.*'],
            ],
        ],
        [
            'label' => 'Caja',
            'icon'  => 'bi-cash-stack',
            'color' => '#10b981',
            'items' => [
                ['label' => 'Cajas',            'icon' => 'bi-safe',         'built' => true, 'route' => 'cajas.index', 'pattern' => 'cajas.*'],
                ['label' => 'Arqueos',          'icon' => 'bi-clipboard-check',  'built' => true, 'route' => 'cash-sessions.index', 'pattern' => 'cash-sessions.*'],
                ['label' => 'Ingresos',         'icon' => 'bi-arrow-down-circle','built' => true, 'route' => 'incomes.index',  'pattern' => 'incomes.*'],
                ['label' => 'Cuentas x cobrar', 'icon' => 'bi-wallet2',          'built' => true, 'route' => 'receivables.index', 'pattern' => 'receivables.*'],
                ['label' => 'Cuentas x pagar',  'icon' => 'bi-credit-card',      'built' => true, 'route' => 'payables.index',    'pattern' => 'payables.*'],
            ],
        ],
        [
            'label' => 'Finanzas',
            'icon'  => 'bi-wallet2',
            'color' => '#ef4444',
            'items' => [
                ['label' => 'Cuentas', 'icon' => 'bi-bank',            'built' => true, 'route' => 'accounts.index', 'pattern' => 'accounts.*'],
                ['label' => 'Gastos',  'icon' => 'bi-arrow-up-circle', 'built' => true, 'route' => 'expenses.index', 'pattern' => 'expenses.*'],
                ['label' => 'Categorías de gasto', 'icon' => 'bi-tags', 'built' => true, 'route' => 'expense-categories.index', 'pattern' => 'expense-categories.*',
                 'visible' => $u->is_super_admin || ($co && $u->hasPermissionInCompany('expense_categories.view', $co))],
            ],
        ],
        [
            'label' => 'Reportes',
            'icon'  => 'bi-graph-up',
            'color' => '#3b82f6',
            'items' => [
                ['label' => 'Reportes', 'icon' => 'bi-bar-chart', 'built' => true, 'route' => 'reports.index', 'pattern' => 'reports.*'],
            ],
        ],
        [
            'label' => 'Marketing',
            'icon'  => 'bi-megaphone',
            'color' => '#e11d48',
            'items' => [
                ['label' => 'Campañas',    'icon' => 'bi-broadcast',          'built' => true, 'route' => 'marketing.campaigns.index', 'pattern' => 'marketing.campaigns.*'],
                ['label' => 'Cumpleaños',  'icon' => 'bi-cake2',              'built' => true, 'route' => 'marketing.birthdays',       'pattern' => 'marketing.birthdays'],
                ['label' => 'Plantillas',  'icon' => 'bi-envelope-paper',     'built' => true, 'route' => 'marketing.templates.index', 'pattern' => 'marketing.templates.*'],
                // Cupones y promociones tienen permisos propios (el resto usa marketing.view).
                ['label' => 'Cupones',     'icon' => 'bi-ticket-perforated',  'built' => true, 'route' => 'marketing.coupons.index',   'pattern' => 'marketing.coupons.*',
                 'visible' => $u->is_super_admin || ($co && $u->hasPermissionInCompany('coupons.view', $co))],
                ['label' => 'Promociones', 'icon' => 'bi-percent',            'built' => true, 'route' => 'marketing.promotions.index', 'pattern' => 'marketing.promotions.*',
                 'visible' => $u->is_super_admin || ($co && $u->hasPermissionInCompany('promotions.view', $co))],
            ],
        ],
        [
            'label' => 'Configuración',
            'icon'  => 'bi-gear',
            'color' => '#64748b',
            'items' => [
                ['label' => 'Mi empresa',       'icon' => 'bi-shop',                 'built' => true, 'route' => 'my-company.edit', 'pattern' => 'my-company.*'],
                ['label' => 'Sucursales',       'icon' => 'bi-diagram-2',            'built' => true, 'route' => 'branches.index', 'pattern' => 'branches.*'],
                ['label' => 'Personal',         'icon' => 'bi-person-vcard',         'built' => true, 'route' => 'personal.index', 'pattern' => 'personal.*'],
                ['label' => 'Cargos',           'icon' => 'bi-briefcase',            'built' => true, 'route' => 'cargos.index',   'pattern' => 'cargos.*'],
                ['label' => 'Horarios',         'icon' => 'bi-clock',                'built' => true, 'route' => 'schedules.index',  'pattern' => 'schedules.*'],
                ['label' => 'Asistencia',       'icon' => 'bi-calendar2-check',      'built' => true, 'route' => 'attendance.index', 'pattern' => 'attendance.index'],
                ['label' => 'Formas de pago',   'icon' => 'bi-credit-card-2-front',  'built' => true, 'route' => 'payment-methods.index', 'pattern' => 'payment-methods.*'],
                ['label' => 'Preferencias',     'icon' => 'bi-sliders',              'built' => true, 'route' => 'settings.edit', 'pattern' => 'settings.*'],
            ],
        ],
        [
            // Sección del operador del SaaS: se muestra completa solo al super admin.
            'label'   => 'Plataforma',
            'icon'    => 'bi-hdd-stack',
            'color'   => '#7c4dff',
            'visible' => (bool) $u->is_super_admin,
            'items'   => [
                ['label' => 'Empresas',      'icon' => 'bi-building',       'built' => true, 'route' => 'companies.index',     'pattern' => 'companies.*'],
                ['label' => 'Planes',        'icon' => 'bi-box-seam',       'built' => true, 'route' => 'plans.index',         'pattern' => 'plans.*'],
                ['label' => 'Monedas',       'icon' => 'bi-cash-stack',     'built' => true, 'route' => 'currencies.index',    'pattern' => 'currencies.*', 'visible' => (bool) $u->is_super_admin],
                ['label' => 'Suscripciones', 'icon' => 'bi-card-checklist', 'built' => true, 'route' => 'subscriptions.index',  'pattern' => 'subscriptions.*'],
                ['label' => 'Roles',         'icon' => 'bi-shield-lock',    'built' => true, 'route' => 'roles.index',          'pattern' => 'roles.*'],
                ['label' => 'Usuarios',      'icon' => 'bi-person-gear',    'built' => true, 'route' => 'users.index',          'pattern' => 'users.*'],
                ['label' => 'Novedades',     'icon' => 'bi-megaphone',      'built' => true, 'route' => 'system-updates.index', 'pattern' => 'system-updates.*', 'visible' => (bool) $u->is_super_admin],
                ['label' => 'Datos de prueba', 'icon' => 'bi-database-add', 'built' => true, 'route' => 'demo-data.index',      'pattern' => 'demo-data.*',     'visible' => (bool) $u->is_super_admin],
            ],
        ],
    ];
@endphp

{{-- Secciones colapsables (la primera es «Principal») --}}
@foreach($sections as $section)
    @php
        // Visibilidad explícita de la sección completa (p. ej. Plataforma: solo super admin).
        if (array_key_exists('visible', $section) && !$section['visible']) continue;

        // Oculta la sección si su módulo no está incluido en el plan (super admin siempre ve).
        $sectionModule = [
            'Clientes' => 'crm', 'Agenda' => 'scheduling', 'Servicios' => 'catalog', 'Ventas' => 'sales',
            'Inventario' => 'inventory', 'Compras' => 'purchasing', 'Caja' => 'finance', 'Finanzas' => 'finance', 'Marketing' => 'marketing',
            'Comisiones' => 'commissions',
        ][$section['label']] ?? null;
        if ($sectionModule && !$u->is_super_admin && !($co && $co->planAllows($sectionModule))) continue;

        $items = array_filter($section['items'], function ($i) use ($u, $co) {
            // Ítems "Próx." (no construidos) siempre se muestran deshabilitados.
            if (!($i['built'] ?? true)) return true;
            // Ítem de un módulo de plan distinto al de su sección (p. ej. Membresías dentro de Clientes).
            if (isset($i['feature']) && !$u->is_super_admin && !($co && $co->planAllows($i['feature']))) return false;
            // Visibilidad explícita (users/roles/sistema) manda.
            if (array_key_exists('visible', $i)) return (bool) $i['visible'];
            // Deriva el permiso <módulo>.view desde el nombre de ruta.
            $module = \Illuminate\Support\Str::before($i['route'] ?? '', '.');
            $module = ['purchase-orders' => 'purchases', 'cash-sessions' => 'cash', 'commission-settlements' => 'commissions'][$module] ?? $module;
            $needed = ['sales.pos' => ['sales.create'], 'sales.index' => ['sales.view', 'sales.create']][$i['route'] ?? ''] ?? [$module . '.view'];
            return $u->is_super_admin || ($co && collect($needed)->contains(fn ($p) => $u->hasPermissionInCompany($p, $co)));
        });
        if (empty($items)) continue;
        $sectionKey = \Illuminate\Support\Str::slug($section['label']);
        $isActive = collect($items)->contains(fn ($i) => ($i['built'] ?? true) && isset($i['pattern']) && request()->routeIs($i['pattern']));
        $collapseId = 'sec-'.$navPrefix.'-'.$sectionKey;
    @endphp

    <div class="nav-section {{ $isActive ? 'is-current' : '' }}" style="--sec: {{ $section['color'] }}">
        <button class="nav-section-toggle" type="button" data-bs-toggle="collapse"
                data-bs-target="#{{ $collapseId }}" aria-expanded="{{ $isActive ? 'true' : 'false' }}"
                data-label="{{ $section['label'] }}" aria-label="{{ $section['label'] }}">
            {{-- Ícono en un cuadro de color; con un punto si la pantalla actual está en esta sección. --}}
            <span class="nav-section-label">
                <span class="nav-sec-icon" @if($isActive) title="Estás en esta sección" @endif><i class="bi {{ $section['icon'] }}"></i></span>
                <span class="nav-text">{{ $section['label'] }}</span>
            </span>
            <span class="nav-sec-end">
                <span class="nav-count" aria-hidden="true">{{ count($items) }}</span>
                <i class="bi bi-chevron-down nav-chevron"></i>
            </span>
        </button>
        <div class="collapse {{ $isActive ? 'show' : '' }}" id="{{ $collapseId }}"
             data-section-key="{{ $sectionKey }}" data-force-open="{{ $isActive ? '1' : '0' }}">
            <ul class="nav flex-column gap-1 nav-section-items">
                @foreach($items as $item)
                    @php $built = $item['built'] ?? true; @endphp
                    <li class="nav-item">
                        @if($built)
                            <a class="nav-link app-link {{ request()->routeIs($item['pattern']) ? 'active' : '' }}" href="{{ route($item['route']) }}">
                                <i class="bi {{ $item['icon'] }}"></i> {{ $item['label'] }}
                            </a>
                        @else
                            <span class="nav-link app-link disabled d-flex justify-content-between align-items-center" aria-disabled="true">
                                <span><i class="bi {{ $item['icon'] }}"></i> {{ $item['label'] }}</span>
                                <span class="nav-badge">Próx.</span>
                            </span>
                        @endif
                    </li>
                @endforeach
            </ul>
        </div>
    </div>
@endforeach

@once
@push('scripts')
<script>
    (function () {
        if (window.__navInit) return;
        window.__navInit = true;
        var KEY = 'navSections';
        function load() { try { return JSON.parse(localStorage.getItem(KEY)) || {}; } catch (e) { return {}; } }
        function save(s) { localStorage.setItem(KEY, JSON.stringify(s)); }
        var state = load();

        // Aplica el estado guardado (excepto secciones activas, que se dejan abiertas).
        document.querySelectorAll('.collapse[data-section-key]').forEach(function (el) {
            if (el.getAttribute('data-force-open') === '1') return;
            var k = el.getAttribute('data-section-key');
            if (Object.prototype.hasOwnProperty.call(state, k)) {
                var btn = document.querySelector('[data-bs-target="#' + el.id + '"]');
                if (state[k]) { el.classList.add('show'); } else { el.classList.remove('show'); }
                if (btn) btn.setAttribute('aria-expanded', state[k] ? 'true' : 'false');
            }
        });

        // Guarda el estado al abrir/cerrar (varias secciones pueden estar abiertas).
        document.addEventListener('shown.bs.collapse', function (e) {
            var k = e.target.getAttribute && e.target.getAttribute('data-section-key');
            if (k) { state[k] = true; save(state); }
        });
        document.addEventListener('hidden.bs.collapse', function (e) {
            var k = e.target.getAttribute && e.target.getAttribute('data-section-key');
            if (k) { state[k] = false; save(state); }
        });

        // ── Menú plegado: barra de íconos con un menú desplegable por sección ──
        var root = document.documentElement;
        var sidebar = document.getElementById('appSidebar');
        var toggle = document.getElementById('navCollapseToggle');
        var desktop = window.matchMedia('(min-width: 992px)');
        var flyout = null, current = null, openTimer = null, closeTimer = null;
        var collapsed = function () { return root.classList.contains('sidebar-collapsed') && desktop.matches; };

        function paintToggle() {
            if (!toggle) return;
            var on = root.classList.contains('sidebar-collapsed');
            toggle.title = on ? 'Mostrar menú' : 'Ocultar menú';
            toggle.setAttribute('aria-expanded', on ? 'false' : 'true');
        }
        paintToggle();
        if (toggle) {
            toggle.addEventListener('click', function () {
                var on = !root.classList.contains('sidebar-collapsed');
                root.classList.toggle('sidebar-collapsed', on);
                try { localStorage.setItem('navCollapsed', on ? '1' : '0'); } catch (e) {}
                closeFlyout();
                paintToggle();
            });
        }
        if (!sidebar) return;

        function closeFlyout() {
            clearTimeout(openTimer); clearTimeout(closeTimer);
            if (flyout) flyout.hidden = true;
            if (current) current.classList.remove('is-open');
            current = null;
        }

        function openFlyout(btn) {
            clearTimeout(closeTimer);
            if (current === btn) return;
            closeFlyout();
            var section = btn.closest('.nav-section');
            var list = section && section.querySelector('.nav-section-items');
            if (!list) return;
            if (!flyout) {
                flyout = document.createElement('div');
                flyout.className = 'nav-flyout';
                flyout.setAttribute('role', 'menu');
                flyout.hidden = true;
                flyout.addEventListener('mouseenter', function () { clearTimeout(closeTimer); });
                flyout.addEventListener('mouseleave', scheduleClose);
                document.body.appendChild(flyout);
            }
            flyout.style.setProperty('--sec', section.style.getPropertyValue('--sec'));
            flyout.innerHTML = '<div class="nav-flyout-title"></div>' + list.outerHTML;
            flyout.querySelector('.nav-flyout-title').textContent = btn.dataset.label || '';
            var r = btn.getBoundingClientRect();
            flyout.hidden = false;
            flyout.style.left = (sidebar.getBoundingClientRect().right + 6) + 'px';
            // Que no se salga por abajo de la ventana.
            flyout.style.top = Math.max(8, Math.min(r.top, window.innerHeight - flyout.offsetHeight - 8)) + 'px';
            btn.classList.add('is-open');
            current = btn;
        }

        function scheduleClose() {
            clearTimeout(openTimer);
            closeTimer = setTimeout(closeFlyout, 250);
        }

        // En modo plegado el clic abre el menú de la sección en vez de desplegarla
        // Bootstrap escucha en `document` en fase de captura, así que este va en `window`
        // (la captura pasa antes por window) para frenarlo.
        window.addEventListener('click', function (e) {
            if (!collapsed()) return;
            var btn = e.target.closest && e.target.closest('#appSidebar .nav-section-toggle');
            if (btn) {
                e.preventDefault();
                e.stopPropagation();
                current === btn ? closeFlyout() : openFlyout(btn);
                return;
            }
            if (flyout && !flyout.hidden && !flyout.contains(e.target)) closeFlyout();
        }, true);

        sidebar.querySelectorAll('.nav-section-toggle').forEach(function (btn) {
            btn.addEventListener('mouseenter', function () {
                if (!collapsed()) return;
                clearTimeout(closeTimer);
                openTimer = setTimeout(function () { openFlyout(btn); }, 120);
            });
            btn.addEventListener('mouseleave', function () { if (collapsed()) scheduleClose(); });
        });

        document.addEventListener('keydown', function (e) { if (e.key === 'Escape') closeFlyout(); });
        sidebar.addEventListener('scroll', closeFlyout);
        window.addEventListener('resize', closeFlyout);
    })();
</script>
@endpush
@endonce
