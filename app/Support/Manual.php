<?php

namespace App\Support;

use App\Models\Company;
use App\Models\CompanySetting;
use App\Models\Personal;
use App\Models\User;
use Illuminate\Support\Facades\Route;

/**
 * Manual de uso de Glamora: una sola fuente para la web (Ayuda › Manual) y la
 * app (GET /api/v1/manual). Cada tema dice qué hace falta para verlo y se
 * muestra solo a quien puede usarlo (módulo del plan + permiso).
 *
 * Tema:
 *   id, module (clave de MODULES), title, summary, keywords
 *   req: plan (módulo del plan), any (basta uno de estos permisos), all (todos),
 *        personal (tiene ficha de personal), multicurrency, super (solo super admin)
 *   web / app: [where (dónde está), route (web: para el botón «Abrir»), steps[]]
 *     — si falta una plataforma, el tema no aplica en ella.
 *   tips[]: consejos y avisos.
 */
class Manual
{
    /** Orden y aspecto de los módulos (ícono de Bootstrap Icons y color del menú). */
    public const MODULES = [
        'inicio'        => ['Primeros pasos', 'bi-rocket-takeoff', '#A85585'],
        'agenda'        => ['Agenda', 'bi-calendar3', '#6366f1'],
        'clientes'      => ['Clientes', 'bi-people-fill', '#ec4899'],
        'servicios'     => ['Servicios', 'bi-scissors', '#a855f7'],
        'ventas'        => ['Ventas', 'bi-cart3', '#14b8a6'],
        'caja'          => ['Caja', 'bi-cash-stack', '#10b981'],
        'finanzas'      => ['Finanzas', 'bi-wallet2', '#ef4444'],
        'comisiones'    => ['Comisiones', 'bi-percent', '#0ea5a4'],
        'inventario'    => ['Inventario', 'bi-box-seam', '#f59e0b'],
        'compras'       => ['Compras', 'bi-truck', '#f97316'],
        'marketing'     => ['Marketing', 'bi-megaphone', '#e11d48'],
        'reportes'      => ['Reportes', 'bi-graph-up', '#3b82f6'],
        'personal'      => ['Equipo', 'bi-person-vcard', '#0891b2'],
        'configuracion' => ['Configuración', 'bi-gear', '#64748b'],
        'plataforma'    => ['Plataforma', 'bi-hdd-stack', '#7c4dff'],
    ];

    /** Temas visibles para el usuario en su empresa, con su módulo, en el orden de MODULES. */
    public static function for(User $user, ?Company $company): array
    {
        $ctx = [
            'user'     => $user,
            'company'  => $company,
            'personal' => $company && Personal::where('company_id', $company->id)->where('user_id', $user->id)->exists(),
            'multi'    => $company && CompanySetting::current($company->id)->isMultiCurrency(),
        ];
        $order = array_flip(array_keys(self::MODULES));

        return collect(self::articles())
            ->filter(fn ($a) => self::allowed($a['req'] ?? [], $ctx))
            ->map(function ($a) {
                // El enlace «Abrir» solo si la ruta existe.
                if (!empty($a['web']['route']) && Route::has($a['web']['route'])) {
                    $a['web']['url'] = route($a['web']['route']);
                }
                unset($a['req']);
                $a['platforms'] = array_values(array_filter(['web', 'app'], fn ($p) => !empty($a[$p])));
                return $a;
            })
            ->sortBy(fn ($a) => $order[$a['module']] ?? 99, SORT_REGULAR, false)
            ->values()->all();
    }

    /** Módulo del manual que corresponde a la pantalla actual (para el botón de ayuda). */
    public static function moduleForRoute(?string $route): ?string
    {
        $prefix = \Illuminate\Support\Str::before((string) $route, '.');

        return [
            'dashboard' => 'inicio', 'attendance' => 'personal', 'appointments' => 'agenda', 'reminders' => 'agenda',
            'clients' => 'clientes', 'memberships' => 'clientes', 'loyalty' => 'clientes',
            'services' => 'servicios', 'service-categories' => 'servicios', 'combos' => 'servicios', 'packages' => 'servicios', 'catalog-settings' => 'servicios',
            'sales' => 'ventas', 'quotes' => 'ventas', 'returns' => 'ventas', 'exchange-rates' => 'ventas', 'gift-cards' => 'ventas',
            'cajas' => 'caja', 'cash-sessions' => 'caja', 'incomes' => 'caja', 'receivables' => 'caja', 'payables' => 'caja',
            'accounts' => 'finanzas', 'expenses' => 'finanzas', 'expense-categories' => 'finanzas',
            'commissions' => 'comisiones', 'commission-settlements' => 'comisiones', 'commission-rules' => 'comisiones',
            'products' => 'inventario', 'product-categories' => 'inventario', 'brands' => 'inventario', 'stock' => 'inventario', 'stock-transfers' => 'inventario',
            'suppliers' => 'compras', 'purchase-orders' => 'compras', 'purchase-returns' => 'compras',
            'marketing' => 'marketing', 'reports' => 'reportes',
            'personal' => 'personal', 'cargos' => 'personal', 'schedules' => 'personal',
            'my-company' => 'configuracion', 'branches' => 'configuracion', 'payment-methods' => 'configuracion', 'settings' => 'configuracion',
            'companies' => 'plataforma', 'plans' => 'plataforma', 'subscriptions' => 'plataforma', 'roles' => 'plataforma', 'users' => 'plataforma', 'currencies' => 'plataforma', 'system-updates' => 'plataforma', 'demo-data' => 'plataforma',
            'updates' => 'inicio', 'notifications' => 'inicio',
        ][$prefix] ?? null;
    }

    /** Módulos que tienen al menos un tema, con su etiqueta, ícono y color. */
    public static function modulesFor(array $articles): array
    {
        $used = collect($articles)->pluck('module')->unique()->flip();

        return collect(self::MODULES)->filter(fn ($m, $k) => $used->has($k))
            ->map(fn ($m, $k) => ['key' => $k, 'label' => $m[0], 'icon' => $m[1], 'color' => $m[2],
                'count' => collect($articles)->where('module', $k)->count()])
            ->values()->all();
    }

    protected static function allowed(array $req, array $ctx): bool
    {
        /** @var User $u */
        $u = $ctx['user'];
        $co = $ctx['company'];
        if (!empty($req['super'])) {
            return (bool) $u->is_super_admin;
        }
        if (!empty($req['personal']) && !$ctx['personal']) {
            return false;
        }
        if (!empty($req['multicurrency']) && !$ctx['multi']) {
            return false;
        }
        if ($u->is_super_admin) {
            return true;
        }
        if (!$co) {
            return empty($req['plan']) && empty($req['any']) && empty($req['all']);
        }
        if (!empty($req['plan']) && !$co->planAllows($req['plan'])) {
            return false;
        }
        $has = fn ($p) => $u->hasPermissionInCompany($p, $co);
        if (!empty($req['any']) && !collect($req['any'])->contains($has)) {
            return false;
        }
        if (!empty($req['all']) && !collect($req['all'])->every($has)) {
            return false;
        }

        return true;
    }

    public static function articles(): array
    {
        return [
            // ───────────── Primeros pasos ─────────────
            [
                'id' => 'inicio-ingresar', 'module' => 'inicio', 'title' => 'Ingresar y moverse por Glamora',
                'summary' => 'Cómo entrar, cambiar de salón y encontrar cada módulo.',
                'keywords' => 'login contraseña menú salón empresa cambiar sesión',
                'web' => ['where' => 'Menú lateral', 'steps' => [
                    'Entra con tu correo y contraseña.',
                    'A la izquierda está el menú: cada sección (Agenda, Ventas, Caja…) se abre y se cierra con un clic. Solo ves lo que tu cargo te permite.',
                    'Cada sección tiene su ícono de color y, cerrada, muestra cuántas pantallas tiene. La sección donde estás lleva un punto verde en su ícono.',
                    '¿Necesitas más espacio? El botón ☰ de la barra de arriba oculta el menú y deja solo una barra de íconos, uno de color por sección. Pasa el mouse o haz clic en un ícono para ver sus pantallas; toca ☰ otra vez para mostrar el menú completo.',
                    'Arriba a la derecha están tus accesos rápidos (abrir caja, marcar entrada) y tu perfil, donde cambias la contraseña o cierras sesión.',
                    'Si trabajas en más de un salón, elige el salón activo desde tu perfil.',
                ]],
                'app' => ['where' => 'Pantalla de inicio', 'steps' => [
                    'Entra con el mismo correo y contraseña de la web.',
                    'Abajo tienes las pestañas principales (Panel, Agenda, Clientes…); el resto está en el menú ☰ de arriba a la izquierda. En el menú, la pantalla donde estás lleva un punto verde en su ícono.',
                    'Toca tu foto para ver tu perfil. Si trabajas en varios salones, usa «Cambiar de salón» en el menú.',
                ]],
                'tips' => ['Si no ves un módulo, tu cargo no tiene permiso o el plan del salón no lo incluye: pídeselo a quien administra el salón.'],
            ],
            [
                'id' => 'inicio-panel', 'module' => 'inicio', 'title' => 'El Panel: el resumen del día',
                'summary' => 'Ventas, citas, caja y avisos de hoy de un vistazo.',
                'keywords' => 'dashboard panel resumen hoy ventas del mes stock bajo',
                'web' => ['where' => 'Principal › Dashboard', 'route' => 'dashboard', 'steps' => [
                    'Muestra las citas de hoy, lo vendido hoy y en el mes, clientes nuevos y productos con stock bajo.',
                    'Si el salón tiene varias sucursales, filtra arriba por sucursal.',
                    'La tarjeta Caja dice si hay una caja abierta y cuánto debería haber en ella.',
                    'Si el salón cobra en varias monedas, verás también lo cobrado hoy en cada moneda y el aviso para cargar el tipo de cambio del día.',
                ]],
                'app' => ['where' => 'Pestaña Panel', 'steps' => [
                    'Muestra lo vendido hoy, las citas, las cajas y la asistencia del equipo, según lo que puedas ver.',
                    'Desliza hacia abajo para actualizar.',
                ]],
                'req' => ['any' => ['sales.view', 'sales.create', 'appointments.view', 'cash.view', 'attendance.view', 'receivables.view']],
            ],
            [
                'id' => 'inicio-notificaciones', 'module' => 'inicio', 'title' => 'Notificaciones y novedades',
                'summary' => 'La campanita: lo que hay que atender hoy y las mejoras de Glamora.',
                'keywords' => 'campanita notificaciones avisos alertas stock bajo citas sin cobrar sin confirmar caja abierta cuentas vencidas tipo de cambio cumpleaños suscripción novedades actualizaciones historial',
                'web' => ['where' => 'Barra superior › Campanita', 'route' => 'updates.history', 'steps' => [
                    'El número rojo sobre la campanita suma los avisos y las novedades que no leíste.',
                    '«Avisos» muestra lo que hay que atender, según lo que tu cargo puede ver: stock bajo, citas atendidas sin cobrar o sin confirmar, cajas abiertas desde otro día, cuentas vencidas, tipo de cambio del día, cumpleaños y vencimiento de la suscripción. Haz clic en un aviso para ir a resolverlo.',
                    'Los avisos desaparecen solos cuando se resuelve el problema (se repone el producto, se cobra la cita…).',
                    '«Novedades» muestra las mejoras de Glamora. Al abrirla se marcan como leídas; «Ver historial de novedades» las muestra todas.',
                    'Quien administra el salón elige qué grupos de avisos se muestran en Configuración › Preferencias › Notificaciones.',
                ]],
                'app' => ['where' => 'Campanita arriba a la derecha', 'steps' => [
                    'Toca la campanita: arriba están los avisos y en la otra pestaña las novedades.',
                    'Toca un aviso para abrir la pantalla donde se resuelve (Agenda, Caja, Cuentas por cobrar, Cumpleaños…).',
                    'Desliza hacia abajo para actualizar.',
                ]],
                'tips' => ['Si un aviso no te sirve, pide a quien administra el salón que apague su grupo en Preferencias.'],
            ],
            [
                'id' => 'inicio-instalar-app', 'module' => 'inicio', 'title' => 'Instalar Glamora en el celular',
                'summary' => 'Agrega Glamora a la pantalla de inicio y ábrela como una app, sin la barra del navegador.',
                'keywords' => 'instalar app celular teléfono móvil android iphone ipad tablet pantalla de inicio acceso directo pwa descargar',
                'web' => ['where' => 'Mi perfil › Instalar app (o en la pantalla de ingreso)', 'steps' => [
                    'Android (Chrome, Edge o Samsung Internet): abre Glamora, toca el ícono de tu perfil arriba a la derecha y elige «Instalar app». Confirma con «Instalar».',
                    'También puedes hacerlo desde la pantalla de ingreso, con «Instalar Glamora en este dispositivo».',
                    'iPhone o iPad: abre Glamora en Safari, toca «Instalar app» y sigue los pasos: botón Compartir ⬆ › «Agregar a pantalla de inicio» › Agregar.',
                    'Glamora queda en la pantalla de inicio con su ícono. Ábrela desde ahí: se ve a pantalla completa, como una app.',
                    'En la computadora, Chrome y Edge también permiten instalarla, desde el mismo menú.',
                ]],
                'tips' => [
                    'Si no ves «Instalar app», es porque ya está instalada o porque tu navegador no lo permite: en Android usa Chrome; en iPhone, Safari.',
                    'Necesita internet: es la misma Glamora de la web, con tus mismos datos y tu misma cuenta.',
                    'Para quitarla, mantén presionado el ícono y elige Eliminar o Desinstalar.',
                ],
            ],
            [
                'id' => 'inicio-asistencia', 'module' => 'inicio', 'title' => 'Marcar mi entrada y salida',
                'summary' => 'Registra tu llegada y tu salida del trabajo.',
                'keywords' => 'asistencia marcar entrada salida tardanza horario',
                'web' => ['where' => 'Barra superior › Marcar entrada', 'route' => 'attendance.mine', 'steps' => [
                    'Al llegar, pulsa «Marcar entrada» en la barra superior. Al irte, el mismo botón dice «Marcar salida».',
                    'En Principal › Mi asistencia ves tus días, horas trabajadas y tardanzas del mes.',
                ]],
                'app' => ['where' => 'Pestaña Asistencia', 'steps' => [
                    'Toca «Marcar entrada» al llegar y «Marcar salida» al irte.',
                    'Debajo ves tu historial del mes con horas y tardanzas.',
                ]],
                'tips' => ['La tardanza se calcula contra tu horario y la tolerancia que fijó el salón.'],
                'req' => ['personal' => true],
            ],
            [
                'id' => 'inicio-mi-horario', 'module' => 'inicio', 'title' => 'Ver mi horario',
                'summary' => 'Los días y horas en que trabajas, y tus excepciones.',
                'keywords' => 'horario turno días libres',
                'app' => ['where' => 'Menú › Mi horario', 'steps' => [
                    'Muestra tu horario de la semana y los días especiales (feriados, permisos).',
                    'Si algo no coincide, avísale a quien maneja los horarios.',
                ]],
                'req' => ['personal' => true],
            ],

            // ───────────── Agenda ─────────────
            [
                'id' => 'agenda-nueva-cita', 'module' => 'agenda', 'title' => 'Agendar una cita',
                'summary' => 'Crea una cita en segundos, incluso para un cliente nuevo.',
                'keywords' => 'cita nueva agendar reservar turno cliente nuevo calendario',
                'web' => ['where' => 'Agenda › Calendario o Citas › Nueva Cita', 'route' => 'appointments.calendar', 'steps' => [
                    'Pulsa «Nueva Cita» o haz clic en un día del calendario (en la vista Semana, en la hora; en la vista Día, en la columna del profesional). Se abre un formulario rápido.',
                    'En Cliente escribe parte del nombre, teléfono o CI y elígelo de la lista.',
                    'Si no existe, escribe su nombre y elige «Crear cliente…» (o «Nuevo cliente»): con nombre y teléfono basta, y queda elegido.',
                    'Elige el servicio (completa precio y duración), el especialista y la hora (la sucursal se completa con la del especialista; puedes cambiarla). Debajo verás su horario y si choca con otra cita.',
                    'Pulsa «Crear cita».',
                ]],
                'app' => ['where' => 'Pestaña Agenda › botón +', 'steps' => [
                    'Toca + para crear una cita.',
                    'Busca al cliente (o créalo ahí mismo), elige servicio, especialista, fecha y hora.',
                    'Guarda: la cita aparece en la agenda del día.',
                ]],
                'tips' => [
                    'Si la hora queda fuera del horario del especialista, el sistema avisa; puedes marcar «Agendar de todos modos».',
                    'Dos citas del mismo especialista no pueden chocar: el sistema no deja guardarla.',
                ],
                'req' => ['plan' => 'scheduling', 'any' => ['appointments.create']],
            ],
            [
                'id' => 'agenda-ver', 'module' => 'agenda', 'title' => 'Ver la agenda y cambiar el estado de una cita',
                'summary' => 'Calendario, lista de citas, confirmaciones y reprogramaciones.',
                'keywords' => 'calendario citas estado confirmada atendida no asistió cancelar reprogramar vista día por profesional columnas equipo detalle tooltip pasar mouse hoy',
                'web' => ['where' => 'Agenda › Calendario / Citas', 'route' => 'appointments.index', 'steps' => [
                    'En Calendario ves el mes, la semana o el día. Elige un profesional para ver solo sus citas y su horario de fondo.',
                    'Pasa el mouse sobre una cita para ver su detalle sin abrirla: cliente y teléfono, servicio, profesional, horario, estado, precio, si está cobrada y su nota. El día de hoy aparece con un borde de color.',
                    'La vista «Día» muestra una columna por profesional: arriba su nombre y cuántas citas tiene, en blanco sus horas de trabajo y rayado si ese día no trabaja. Haz clic en un hueco de su columna para agendarle una cita a esa hora.',
                    'En Citas tienes la lista con filtros por estado, fecha y cliente.',
                    'Abre una cita para editarla o cambiar su estado: pendiente, confirmada, en atención, completada, no asistió o cancelada.',
                ]],
                'app' => ['where' => 'Pestaña Agenda', 'steps' => [
                    'Cambia de día con las flechas o el calendario.',
                    'Toca una cita para ver el detalle, cambiar su estado o reprogramarla.',
                    'Si solo tienes tu propia agenda, ves únicamente tus citas.',
                ]],
                'req' => ['plan' => 'scheduling', 'any' => ['appointments.view']],
            ],
            [
                'id' => 'agenda-atender-cobrar', 'module' => 'agenda', 'title' => 'Atender y cobrar una cita',
                'summary' => 'Del día de la cita al cobro: Atender → Cobrar → Completada, ligada a su venta.',
                'keywords' => 'atender en atención llegó cliente cobrar cita venta completada cobrada sin cobrar punto de venta',
                'web' => ['where' => 'Agenda › Citas, el Calendario o el Panel', 'route' => 'appointments.index', 'steps' => [
                    'Llegó el cliente: en su cita pulsa «Atender». La cita queda «En atención» (morado).',
                    'Al terminar el servicio pulsa «Cobrar»: se abre el Punto de Venta con el cliente, el servicio, el profesional y el precio de la cita. Puedes agregar productos o propina.',
                    'Si el cliente tiene otras citas ese día en atención, se cargan juntas para cobrarlas en una sola venta.',
                    'Al cobrar, la cita pasa sola a «Completada» y muestra «Cobrada · número de venta». La venta indica de qué cita viene.',
                ]],
                'app' => ['where' => 'Pestaña Agenda › toca la cita', 'steps' => [
                    'Toca «Atender» cuando llegue el cliente.',
                    'Al terminar toca «Cobrar»: se abre el cobro ya armado. Al cobrar, la cita queda completada y cobrada.',
                ]],
                'tips' => [
                    '«Citas atendidas sin cobrar» (en el Panel y en Citas) avisa de lo que se atendió en los últimos 7 días y no se cobró.',
                    'Una cita cobrada no cambia de estado ni se cobra dos veces. Si anulas la venta, la cita vuelve a quedar sin cobrar.',
                ],
                'req' => ['plan' => 'scheduling', 'any' => ['appointments.edit', 'sales.create']],
            ],
            [
                'id' => 'agenda-mis-citas', 'module' => 'agenda', 'title' => 'Mis citas del día',
                'summary' => 'Las citas que tienes asignadas.',
                'keywords' => 'mis citas agenda propia',
                'app' => ['where' => 'Pestaña Agenda', 'steps' => [
                    'Muestra las citas asignadas a ti, día por día.',
                    'Toca una cita para ver al cliente, el servicio y sus notas.',
                ]],
                'req' => ['plan' => 'scheduling', 'personal' => true],
            ],
            [
                'id' => 'agenda-recordatorios', 'module' => 'agenda', 'title' => 'Recordar las citas por WhatsApp',
                'summary' => 'Avisa a cada cliente de su cita con un clic.',
                'keywords' => 'recordatorio whatsapp mensaje confirmar mañana plantilla',
                'web' => ['where' => 'Agenda › Recordatorios', 'route' => 'reminders.index', 'steps' => [
                    'Elige el día (por defecto, mañana).',
                    'Pulsa WhatsApp en cada cita: el mensaje se arma solo con la plantilla.',
                    'Cuando el cliente responda, márcala como «Confirmó».',
                ]],
                'app' => ['where' => 'Menú › Recordatorios', 'steps' => [
                    'Elige el día y toca WhatsApp en cada cita para enviar el recordatorio.',
                ]],
                'tips' => ['El texto se cambia en Marketing › Plantillas.'],
                'req' => ['plan' => 'scheduling', 'any' => ['reminders.view']],
            ],

            // ───────────── Clientes ─────────────
            [
                'id' => 'clientes-registrar', 'module' => 'clientes', 'title' => 'Registrar y buscar clientes',
                'summary' => 'Alta de clientes y búsqueda por nombre, teléfono o documento.',
                'keywords' => 'cliente nuevo registrar buscar teléfono ci documento',
                'web' => ['where' => 'Clientes › Clientes', 'route' => 'clients.index', 'steps' => [
                    'Usa el buscador para encontrar a un cliente.',
                    'Pulsa «Nuevo cliente»: solo el nombre es obligatorio; el teléfono sirve para WhatsApp.',
                    'También puedes crearlo sin salir de una cita o de una venta.',
                ]],
                'app' => ['where' => 'Pestaña Clientes', 'steps' => [
                    'Busca por nombre, teléfono o documento.',
                    'Toca + para registrar un cliente nuevo.',
                ]],
                'req' => ['plan' => 'crm', 'any' => ['clients.view']],
            ],
            [
                'id' => 'clientes-ficha', 'module' => 'clientes', 'title' => 'La ficha del cliente',
                'summary' => 'Historial de citas y compras, beneficios, deuda y fotos.',
                'keywords' => 'ficha historial compras citas deuda saldo a favor membresía puntos',
                'web' => ['where' => 'Clientes › Clientes › Ver', 'route' => 'clients.index', 'steps' => [
                    'Abre un cliente para ver sus datos, últimas citas y compras.',
                    'Ahí ves también su membresía, paquetes, puntos, saldo a favor y lo que debe.',
                    'Desde la ficha puedes editar sus datos y su límite de crédito.',
                ]],
                'app' => ['where' => 'Clientes › tocar un cliente', 'steps' => [
                    'Muestra sus datos, indicadores, últimas citas y compras y sus beneficios.',
                ]],
                'req' => ['plan' => 'crm', 'any' => ['clients.view']],
            ],
            [
                'id' => 'clientes-fotos', 'module' => 'clientes', 'title' => 'Fotos antes y después',
                'summary' => 'Guarda el resultado de cada trabajo en la ficha del cliente.',
                'keywords' => 'fotos antes después cámara galería',
                'web' => ['where' => 'Ficha del cliente › Fotos', 'route' => 'clients.index', 'steps' => [
                    'En la ficha, en Fotos, elige la imagen o pulsa «Tomar foto».',
                    'Indica si es «antes», «después» u otra y guarda.',
                ]],
                'app' => ['where' => 'Ficha del cliente › Fotos', 'steps' => [
                    'Agrega una foto con la cámara o desde la galería.',
                    'Indica si es antes o después y guarda.',
                ]],
                'req' => ['plan' => 'crm', 'any' => ['photos.view']],
            ],
            [
                'id' => 'clientes-membresias', 'module' => 'clientes', 'title' => 'Membresías',
                'summary' => 'Planes con descuento o sesiones incluidas para clientes frecuentes.',
                'keywords' => 'membresía plan descuento sesiones vender',
                'web' => ['where' => 'Clientes › Membresías', 'route' => 'memberships.index', 'steps' => [
                    'En «Planes» crea cada plan: precio, duración, descuento y sesiones incluidas.',
                    'La membresía se vende en el Punto de Venta, como cualquier ítem.',
                    'Al cobrar a un cliente con membresía, el descuento o la sesión se aplica solo.',
                ]],
                'req' => ['plan' => 'loyalty', 'any' => ['memberships.view']],
            ],
            [
                'id' => 'clientes-puntos', 'module' => 'clientes', 'title' => 'Programa de puntos',
                'summary' => 'Los clientes acumulan puntos al comprar y los canjean como descuento.',
                'keywords' => 'puntos fidelización canje ajuste',
                'web' => ['where' => 'Clientes › Fidelización', 'route' => 'loyalty.index', 'steps' => [
                    'Configura cuánto hay que gastar para ganar un punto y cuánto vale cada punto.',
                    'Los puntos se suman solos al cobrar y se canjean en el Punto de Venta.',
                    'Con permiso, puedes registrar un ajuste manual con su motivo.',
                ]],
                'req' => ['plan' => 'loyalty', 'any' => ['loyalty.view']],
            ],

            // ───────────── Servicios ─────────────
            [
                'id' => 'servicios-alta', 'module' => 'servicios', 'title' => 'Crear servicios y categorías',
                'summary' => 'El catálogo de lo que ofrece el salón, con precio y duración.',
                'keywords' => 'servicio nuevo precio duración categoría imagen',
                'web' => ['where' => 'Servicios › Servicios › Nuevo servicio', 'route' => 'services.index', 'steps' => [
                    'Escribe el nombre, el precio y la duración en minutos.',
                    'Elige la categoría. Si no existe, escríbela y elige «Agregar…»: se crea sola al guardar el servicio.',
                    'Opcional: una imagen y si se muestra en el catálogo en línea.',
                ]],
                'app' => ['where' => 'Menú › Servicios', 'steps' => [
                    'Busca servicios y, con permiso, toca «Nuevo» o uno existente para editarlo.',
                ]],
                'tips' => ['La comisión del servicio se configura en Comisiones › Reglas.'],
                'req' => ['plan' => 'catalog', 'any' => ['services.view']],
            ],
            [
                'id' => 'servicios-combos', 'module' => 'servicios', 'title' => 'Combos y paquetes',
                'summary' => 'Varios servicios a un precio especial, o sesiones prepagadas.',
                'keywords' => 'combo paquete sesiones prepago',
                'web' => ['where' => 'Servicios › Combos y Paquetes', 'route' => 'combos.index', 'steps' => [
                    'Combo: junta servicios o productos y ponle un precio; se cobra todo junto en el Punto de Venta.',
                    'Paquete: el cliente paga por adelantado varias sesiones y las va usando; cada visita descuenta una.',
                    'En «Vendidos» ves cuántas sesiones le quedan a cada cliente.',
                ]],
                'req' => ['plan' => 'catalog', 'any' => ['combos.view', 'packages.view']],
            ],
            [
                'id' => 'servicios-catalogo', 'module' => 'servicios', 'title' => 'Catálogo en línea',
                'summary' => 'Una página pública con tus servicios para compartir por WhatsApp o QR.',
                'keywords' => 'catálogo público enlace qr pdf whatsapp compartir',
                'web' => ['where' => 'Servicios › Catálogo en línea', 'route' => 'catalog-settings.index', 'steps' => [
                    'Elige el enlace del catálogo y qué mostrar.',
                    'Comparte el enlace por WhatsApp, descarga el QR o un PDF.',
                ]],
                'app' => ['where' => 'Configuración › Catálogo en línea', 'steps' => [
                    'Copia o comparte el enlace del catálogo y su QR.',
                ]],
                'req' => ['plan' => 'catalog', 'any' => ['services.view']],
            ],

            // ───────────── Ventas ─────────────
            [
                'id' => 'ventas-cobrar', 'module' => 'ventas', 'title' => 'Cobrar en el Punto de Venta',
                'summary' => 'Agregar servicios y productos, aplicar beneficios y cobrar.',
                'keywords' => 'pos punto de venta cobrar ventana de cobro confirmar cobro ticket vuelto propina descuento cupón',
                'web' => ['where' => 'Ventas › Punto de Venta', 'route' => 'sales.pos', 'steps' => [
                    'Busca con la tecla / y agrega con Enter (o toca la tarjeta del servicio o producto).',
                    'Elige el cliente para aplicar su membresía, paquete, puntos, cupón o saldo a favor, e indica el profesional de cada servicio (para su comisión).',
                    'Pulsa «Cobrar» (o Ctrl + Enter): se abre la ventana de cobro con el monto a cobrar.',
                    'Ahí agrega descuento, cupón, puntos, saldo a favor o propina (con botones de 5, 10 y 15 %). Si pagan con una gift card, toca «+ Pagar con gift card» y escribe su código.',
                    'Elige la forma de pago y la caja abierta. En efectivo escribe cuánto te dieron o toca un monto rápido: el sistema calcula el vuelto.',
                    'Pulsa «Confirmar cobro» (o Ctrl + Enter otra vez). Puedes imprimir el ticket.',
                ]],
                'app' => ['where' => 'Menú › Cobrar', 'steps' => [
                    'Elige la caja, agrega servicios y productos y elige el cliente.',
                    'Elige la forma de pago y confirma el cobro.',
                ]],
                'tips' => ['La venta queda en la sucursal de la caja con la que cobras.'],
                'req' => ['plan' => 'sales', 'any' => ['sales.create']],
            ],
            [
                'id' => 'ventas-pago-mixto', 'module' => 'ventas', 'title' => 'Pagar con varias formas o monedas',
                'summary' => 'Parte en efectivo y parte con QR o tarjeta, o en otra moneda.',
                'keywords' => 'pago mixto dividir dividido varias formas divisa dólar vuelto efectivo qr',
                'web' => ['where' => 'Punto de Venta › Cobrar › Forma de pago', 'route' => 'sales.pos', 'steps' => [
                    'Si el salón cobra en una sola moneda, toca «Dividir en varios pagos» (aparece si está encendido en Preferencias).',
                    'En la primera línea elige la forma de pago y escribe el monto; la segunda toma lo que falta.',
                    'Pulsa «+ Agregar otro pago» y completa el resto con otra forma.',
                    'Si un pago es en otra moneda, escribe el monto en esa moneda: se convierte con el tipo de cambio del día.',
                    'Si pagaron de más en efectivo, elige en qué forma entregas el vuelto.',
                ]],
                'app' => ['where' => 'Cobrar › Forma de pago', 'steps' => [
                    'Toca «Dividir en varios pagos» (en una sola moneda) y agrega una línea por cada forma o moneda hasta cubrir el total.',
                    'Para volver a un solo pago, toca «Pagar con una sola forma».',
                ]],
                'tips' => [
                    'Cada pago entra a la caja en su forma. Solo un pago en efectivo puede dar vuelto.',
                    'En una sola moneda, quien administra el salón lo enciende en Configuración › Preferencias › «Permitir dividir el pago». Con varias monedas siempre está disponible.',
                ],
                'req' => ['plan' => 'sales', 'any' => ['sales.create']],
            ],
            [
                'id' => 'ventas-gift-cards', 'module' => 'ventas', 'title' => 'Gift cards (tarjetas de regalo)',
                'summary' => 'Vender o regalar una gift card, imprimir lotes para tener listas, enviarlas y cobrar con ellas.',
                'keywords' => 'gift card giftcard tarjeta de regalo regalo vale bono código saldo canjear whatsapp imprimir qr compartir imagen foto enlace link vista previa lote masivo imprimir varias activar cortesía regalo sorteo premio',
                'web' => ['where' => 'Ventas › Gift cards', 'route' => 'gift-cards.index', 'steps' => [
                    'Pulsa «Vender gift card», elige un monto rápido o escribe otro, y completa Para, De y el mensaje.',
                    'Indica hasta cuándo vale (o marca «No vence»), la forma de pago y en qué caja o cuenta entra el dinero.',
                    'Al guardar se genera su código (por ejemplo GC-7KQ2-M9XA). Imprímela con su QR o envíala por WhatsApp a quien la recibe.',
                    'El mensaje de WhatsApp lleva un enlace a la tarjeta: en el chat se ve la tarjeta como vista previa y, al abrirlo, quien la recibe ve su saldo, el código y hasta cuándo vale. Si la gift card se agota, vence o se anula, el enlace deja de mostrarla.',
                    'Con «Compartir imagen» se arma la tarjeta como foto (logo, monto, Para/De, mensaje, código y QR). En el celular se abre el menú de compartir para mandarla por WhatsApp u otra app; en la computadora se descarga para adjuntarla.',
                    'Para cobrar con ella: en el Punto de Venta, en la ventana de cobro, toca «+ Pagar con gift card» y escribe el código. Usa lo más posible del saldo; si quieres usar menos, escribe cuánto.',
                    'El saldo que queda se puede usar en otras visitas. En su ficha ves el saldo y en qué ventas se usó.',
                    'Si se vendió por error y no se usó, puedes anularla: se devuelve su cobro.',
                    'Para tener tarjetas impresas listas para vender: en «Lotes para imprimir» toca «Crear lote», indica cuántas, el monto y cuántos meses valen desde la venta. Imprime la hoja (10 tarjetas por A4, tamaño tarjeta de crédito) y recórtalas por la línea punteada.',
                    'Las tarjetas de un lote nacen «Sin activar»: no sirven para pagar ni mueven dinero. Al venderla, escribe su código en el buscador de Gift cards (o escanea el QR), elige la forma de pago y la caja, y toca «Activar». Para y De se escriben a mano en la tarjeta o se cargan en el sistema.',
                    'Para regalar una (sorteo, cumpleaños, compensación), elige «Cortesía» al vender o al activar e indica el motivo. No entra dinero.',
                    'Si se pierden tarjetas de un lote sin vender, en «Lotes para imprimir» usa «Anular las sin activar».',
                ]],
                'app' => ['where' => 'Menú › Gift cards', 'steps' => [
                    'Escribe el código para ver el saldo, hasta cuándo vale y en qué ventas se usó.',
                    'Si se puede usar, toca «Compartir imagen»: ves la tarjeta (logo, monto, Para/De, mensaje, código y QR) y al tocar «Compartir» eliges WhatsApp u otra app.',
                    'Si es una tarjeta impresa «Sin activar», toca «Activar tarjeta»: elige Venta (forma de pago y caja o cuenta) o Cortesía (con su motivo), y si quieres carga Para y De. Recién ahí sirve para pagar.',
                    'Para cobrar con ella, en Cobrar escribe el código en «Gift card».',
                ]],
                'tips' => [
                    'Vender una gift card no cuenta como venta: es dinero que entra a la caja por adelantado. La venta se cuenta cuando la usan, y lo pagado con ella no vuelve a entrar a la caja.',
                    'Quien tenga el código, la imagen o el enlace puede usar la gift card: mándalos solo a quien la recibe.',
                    'Lo pagado con una gift card de cortesía cuenta como descuento en el reporte de Ganancias, porque ese dinero nunca entró. Regalar gift cards pide el permiso «Regalar gift cards».',
                    'Al imprimir un lote: papel A4, escala 100 % y «Gráficos de fondo» activado.',
                    'La gift card no cubre la propina. La vigencia que se propone y los montos rápidos se cambian en Configuración › Preferencias.',
                ],
                'req' => ['plan' => 'sales', 'any' => ['gift-cards.view', 'sales.create']],
            ],
            [
                'id' => 'ventas-credito', 'module' => 'ventas', 'title' => 'Vender a crédito',
                'summary' => 'El cliente paga después (o deja un adelanto).',
                'keywords' => 'crédito fiado deuda adelanto anticipo',
                'web' => ['where' => 'Punto de Venta › Venta a crédito', 'route' => 'sales.pos', 'steps' => [
                    'Elige un cliente con crédito habilitado (su límite se fija en su ficha).',
                    'Activa «Venta a crédito», indica el adelanto si lo hay y la fecha de vencimiento.',
                    'Lo pendiente queda en Caja › Cuentas x cobrar.',
                ]],
                'req' => ['plan' => 'sales', 'any' => ['sales.create']],
            ],
            [
                'id' => 'ventas-historial', 'module' => 'ventas', 'title' => 'Ver, imprimir o anular ventas',
                'summary' => 'Historial de ventas con su detalle y su ticket.',
                'keywords' => 'ventas historial anular reimprimir ticket logo',
                'web' => ['where' => 'Ventas › Ventas', 'route' => 'sales.index', 'steps' => [
                    'Busca la venta y pulsa «Ver» para el detalle: ítems, pagos y comisiones.',
                    'Desde ahí puedes reimprimir el ticket. Lleva arriba el logo de tu empresa (se carga en Mi empresa); si no tienes logo, sale solo con el nombre.',
                    'Con permiso, puedes anular la venta: se revierte el dinero, el stock y las comisiones.',
                ]],
                'app' => ['where' => 'Menú › Ventas', 'steps' => [
                    'Lista de ventas del día; toca una para ver su detalle.',
                ]],
                'req' => ['plan' => 'sales', 'any' => ['sales.view', 'sales.create']],
            ],
            [
                'id' => 'ventas-cotizaciones', 'module' => 'ventas', 'title' => 'Cotizaciones',
                'summary' => 'Presupuestos que luego se convierten en venta con un clic.',
                'keywords' => 'cotización presupuesto proforma convertir',
                'web' => ['where' => 'Ventas › Cotizaciones', 'route' => 'quotes.index', 'steps' => [
                    'Arma la cotización en el Punto de Venta y guárdala como cotización.',
                    'Imprímela o envíala por WhatsApp.',
                    'Cuando el cliente acepte, ábrela y pulsa «Convertir en venta».',
                ]],
                'req' => ['plan' => 'sales', 'any' => ['quotes.view']],
            ],
            [
                'id' => 'ventas-devoluciones', 'module' => 'ventas', 'title' => 'Devoluciones de clientes',
                'summary' => 'Devolver una parte o toda una venta.',
                'keywords' => 'devolución reembolso saldo a favor',
                'web' => ['where' => 'Ventas › Devoluciones', 'route' => 'returns.index', 'steps' => [
                    'Busca la venta y elige qué ítems y cantidades se devuelven.',
                    'Elige cómo reembolsas: dinero de la caja, saldo a favor del cliente o descuento de su deuda.',
                ]],
                'req' => ['plan' => 'sales', 'any' => ['returns.view']],
            ],
            [
                'id' => 'ventas-tipo-cambio', 'module' => 'ventas', 'title' => 'Cargar el tipo de cambio del día',
                'summary' => 'Necesario para cobrar en otras monedas.',
                'keywords' => 'tipo de cambio dólar usdt divisa cotización',
                'web' => ['where' => 'Ventas › Tipos de cambio', 'route' => 'exchange-rates.index', 'steps' => [
                    'Cada día, confirma el cambio de cada moneda: viene cargado el de ayer.',
                    'Escríbelo como «1 USD = 36,50 Bs» y guarda.',
                ]],
                'app' => ['where' => 'Menú › Tipos de cambio', 'steps' => [
                    'Revisa el valor sugerido (el de ayer), corrígelo si cambió y guarda.',
                ]],
                'tips' => ['Sin el cambio de hoy no se puede cobrar en esa moneda; lo ya cobrado no cambia aunque el cambio suba.'],
                'req' => ['multicurrency' => true, 'any' => ['exchange_rates.edit']],
            ],

            // ───────────── Caja ─────────────
            [
                'id' => 'caja-abrir-cerrar', 'module' => 'caja', 'title' => 'Abrir y cerrar la caja',
                'summary' => 'El turno de caja: fondo inicial, conteo y diferencia.',
                'keywords' => 'abrir caja cerrar arqueo conteo billetes fondo diferencia',
                'web' => ['where' => 'Barra superior › Abrir caja · Caja › Arqueos', 'route' => 'cash-sessions.index', 'steps' => [
                    'Pulsa «Abrir caja», elige la caja y escribe el fondo inicial (en cada moneda si aplica).',
                    'Durante el día, cada cobro en efectivo suma al cajón.',
                    'Al cerrar, cuenta el efectivo (total o por billetes y monedas). El sistema muestra si sobra o falta.',
                    'En Arqueos quedan todos los cierres con su detalle.',
                ]],
                'app' => ['where' => 'Menú › Caja', 'steps' => [
                    'Abre la caja con su fondo inicial.',
                    'Registra ingresos o egresos de efectivo si hace falta.',
                    'Ciérrala contando el efectivo de cada moneda.',
                ]],
                'req' => ['plan' => 'finance', 'any' => ['cash.view', 'cash.open']],
            ],
            [
                'id' => 'caja-movimientos', 'module' => 'caja', 'title' => 'Ingresos y retiros de efectivo',
                'summary' => 'Dinero que entra o sale de la caja sin ser una venta.',
                'keywords' => 'ingreso egreso retiro efectivo movimiento caja',
                'web' => ['where' => 'Caja › Ingresos', 'route' => 'incomes.index', 'steps' => [
                    'Registra el ingreso (o retiro) con su concepto y monto.',
                    'Si te equivocaste, anúlalo: queda el registro de quién y cuándo.',
                ]],
                'req' => ['plan' => 'finance', 'any' => ['incomes.view', 'cash.move']],
            ],
            [
                'id' => 'caja-cxc', 'module' => 'caja', 'title' => 'Cuentas por cobrar',
                'summary' => 'Lo que deben los clientes y sus abonos.',
                'keywords' => 'cuentas por cobrar deuda abono cobrar crédito estado de cuenta',
                'web' => ['where' => 'Caja › Cuentas x cobrar', 'route' => 'receivables.index', 'steps' => [
                    'Ves cada cliente con su deuda y vencimientos.',
                    'Abre el estado de cuenta y registra un abono con su forma de pago.',
                ]],
                'app' => ['where' => 'Menú › Cuentas por cobrar', 'steps' => [
                    'Busca al cliente y registra su abono.',
                ]],
                'req' => ['plan' => 'finance', 'any' => ['receivables.view']],
            ],
            [
                'id' => 'caja-cxp', 'module' => 'caja', 'title' => 'Cuentas por pagar',
                'summary' => 'Lo que el salón debe a proveedores.',
                'keywords' => 'cuentas por pagar proveedor deuda pagar',
                'web' => ['where' => 'Caja › Cuentas x pagar', 'route' => 'payables.index', 'steps' => [
                    'Las compras a crédito aparecen aquí con su vencimiento.',
                    'Registra cada pago desde una caja o una cuenta.',
                ]],
                'req' => ['plan' => 'finance', 'any' => ['payables.view']],
            ],

            // ───────────── Finanzas ─────────────
            [
                'id' => 'finanzas-cuentas', 'module' => 'finanzas', 'title' => 'Cuentas: banco, billeteras y caja chica',
                'summary' => 'Dónde está el dinero del salón y sus movimientos.',
                'keywords' => 'cuenta banco billetera binance traspaso aporte retiro saldo',
                'web' => ['where' => 'Finanzas › Cuentas', 'route' => 'accounts.index', 'steps' => [
                    'Crea una cuenta por cada lugar donde guardas dinero, con su moneda.',
                    'Las formas de pago con cuenta destino depositan ahí solas.',
                    'Usa «Traspaso» para mover dinero entre cuentas o desde la caja, y aportes o retiros para lo demás.',
                ]],
                'app' => ['where' => 'Menú › Finanzas › Cuentas', 'steps' => [
                    'Consulta el saldo de cada cuenta y registra traspasos.',
                ]],
                'req' => ['plan' => 'finance', 'any' => ['accounts.view']],
            ],
            [
                'id' => 'finanzas-gastos', 'module' => 'finanzas', 'title' => 'Registrar gastos',
                'summary' => 'Pagos de alquiler, servicios, insumos, sueldos…',
                'keywords' => 'gasto egreso pagar alquiler luz categoría proveedor',
                'web' => ['where' => 'Finanzas › Gastos', 'route' => 'expenses.index', 'steps' => [
                    'Pulsa «Nuevo gasto», elige la categoría, el monto y de dónde sale el dinero (una caja abierta o una cuenta).',
                    'Opcional: proveedor o persona y comprobante.',
                ]],
                'app' => ['where' => 'Menú › Gastos', 'steps' => [
                    'Toca + , elige la categoría, el monto y de dónde sale el dinero.',
                ]],
                'req' => ['plan' => 'finance', 'any' => ['expenses.view']],
            ],

            // ───────────── Comisiones ─────────────
            [
                'id' => 'comisiones-mias', 'module' => 'comisiones', 'title' => 'Mis comisiones',
                'summary' => 'Lo que ganaste por tus servicios y lo que te pagaron.',
                'keywords' => 'mis comisiones ganancia pago liquidación',
                'web' => ['where' => 'Comisiones › Mis comisiones', 'route' => 'commissions.mine', 'steps' => [
                    'Ves lo pendiente de cobrar, por moneda, y el detalle de cada servicio.',
                    'Abajo, las liquidaciones que ya te pagaron.',
                ]],
                'app' => ['where' => 'Pestaña Comisiones (o Menú › Mis comisiones)', 'steps' => [
                    'Muestra tu pendiente y tus pagos recibidos.',
                ]],
                'req' => ['plan' => 'commissions', 'personal' => true],
            ],
            [
                'id' => 'comisiones-reglas', 'module' => 'comisiones', 'title' => 'Reglas de comisión',
                'summary' => 'Cuánto gana cada profesional por servicio, categoría o producto.',
                'keywords' => 'regla comisión porcentaje monto fijo profesional',
                'web' => ['where' => 'Comisiones › Reglas', 'route' => 'commission-rules.index', 'steps' => [
                    'Crea una regla: a qué se aplica (servicio, categoría, productos), a quién y si es % o monto fijo.',
                    'Gana la regla más específica (por ejemplo, la del profesional sobre la general).',
                ]],
                'req' => ['plan' => 'commissions', 'any' => ['commission-rules.view']],
            ],
            [
                'id' => 'comisiones-liquidar', 'module' => 'comisiones', 'title' => 'Liquidar comisiones',
                'summary' => 'Pagar al equipo lo que ganó.',
                'keywords' => 'liquidar pagar comisiones propinas moneda',
                'web' => ['where' => 'Comisiones › Comisiones / Liquidaciones', 'route' => 'commissions.index', 'steps' => [
                    'En Comisiones ves lo devengado por persona y período.',
                    'Pulsa «Liquidar», elige de qué caja o cuenta sale el dinero y confirma.',
                    'Si el salón cobra en varias monedas, cada moneda se liquida por separado.',
                ]],
                'req' => ['plan' => 'commissions', 'any' => ['commissions.view']],
            ],

            // ───────────── Inventario ─────────────
            [
                'id' => 'inventario-productos', 'module' => 'inventario', 'title' => 'Productos, categorías y marcas',
                'summary' => 'Lo que se vende o se usa como insumo.',
                'keywords' => 'producto nuevo precio costo stock mínimo marca categoría',
                'web' => ['where' => 'Inventario › Productos', 'route' => 'products.index', 'steps' => [
                    'Crea el producto con su precio, costo y stock mínimo.',
                    'Elige su categoría y marca (con el buscador de la lista).',
                    '¿No existe la categoría o la marca? Escríbela y elige «Agregar…»: se crea sola al guardar el producto.',
                ]],
                'req' => ['plan' => 'inventory', 'any' => ['products.view']],
            ],
            [
                'id' => 'inventario-existencias', 'module' => 'inventario', 'title' => 'Existencias y traspasos',
                'summary' => 'Cuánto hay en cada sucursal, ajustes y traspasos.',
                'keywords' => 'stock existencias ajuste entrada salida traspaso almacén sucursal',
                'web' => ['where' => 'Inventario › Existencias / Traspasos', 'route' => 'stock.index', 'steps' => [
                    'En Existencias ves el stock por almacén y los movimientos.',
                    'Registra entradas, salidas o ajustes con su motivo.',
                    'En Traspasos mueves productos de una sucursal a otra.',
                ]],
                'req' => ['plan' => 'inventory', 'any' => ['stock.view']],
            ],

            // ───────────── Compras ─────────────
            [
                'id' => 'compras-ordenes', 'module' => 'compras', 'title' => 'Proveedores y órdenes de compra',
                'summary' => 'Pedir mercadería y recibirla en el inventario.',
                'keywords' => 'compra orden proveedor recepción recibir crédito devolución',
                'web' => ['where' => 'Compras › Órdenes', 'route' => 'purchase-orders.index', 'steps' => [
                    'Registra al proveedor en Compras › Proveedores.',
                    'Crea la orden con los productos, cantidades y costos.',
                    'Al llegar la mercadería, regístrala en Recepciones: el stock sube solo.',
                    'Si se paga después, la deuda queda en Cuentas x pagar.',
                ]],
                'req' => ['plan' => 'purchasing', 'any' => ['purchases.view', 'suppliers.view']],
            ],

            // ───────────── Marketing ─────────────
            [
                'id' => 'marketing-cumpleanos', 'module' => 'marketing', 'title' => 'Saludos de cumpleaños',
                'summary' => 'Saluda a tus clientes por WhatsApp y regálales un cupón.',
                'keywords' => 'cumpleaños saludo whatsapp cupón regalo',
                'web' => ['where' => 'Marketing › Cumpleaños', 'route' => 'marketing.birthdays', 'steps' => [
                    'Ves quién cumple hoy y en los próximos días.',
                    'Elige una plantilla y, si quieres, un cupón; pulsa WhatsApp para enviar.',
                ]],
                'app' => ['where' => 'Menú › Cumpleaños', 'steps' => [
                    'Toca WhatsApp junto a cada cliente para saludarlo.',
                ]],
                'req' => ['plan' => 'marketing', 'any' => ['marketing.view']],
            ],
            [
                'id' => 'marketing-campanas', 'module' => 'marketing', 'title' => 'Campañas y plantillas',
                'summary' => 'Mensajes a grupos de clientes.',
                'keywords' => 'campaña mensaje masivo plantilla segmento',
                'web' => ['where' => 'Marketing › Campañas / Plantillas', 'route' => 'marketing.campaigns.index', 'steps' => [
                    'Crea plantillas reutilizables (recordatorio, cumpleaños, promociones).',
                    'Arma una campaña: a quién (por servicio, membresía, cumpleaños…), el mensaje y el cupón.',
                    'Envíala cliente por cliente por WhatsApp y sigue a quién ya se le envió.',
                ]],
                'req' => ['plan' => 'marketing', 'any' => ['marketing.view']],
            ],
            [
                'id' => 'marketing-cupones', 'module' => 'marketing', 'title' => 'Cupones y promociones',
                'summary' => 'Descuentos con código o automáticos.',
                'keywords' => 'cupón código descuento promoción 2x1',
                'web' => ['where' => 'Marketing › Cupones / Promociones', 'route' => 'marketing.coupons.index', 'steps' => [
                    'Cupón: un código con descuento (% o monto), vigencia y límites; se escribe en el Punto de Venta.',
                    'Promoción: un descuento que se aplica solo a un servicio o categoría en sus fechas.',
                ]],
                'req' => ['plan' => 'marketing', 'any' => ['coupons.view', 'promotions.view']],
            ],

            // ───────────── Reportes ─────────────
            [
                'id' => 'reportes-ver', 'module' => 'reportes', 'title' => 'Reportes del salón',
                'summary' => 'Ventas, servicios, clientes, inventario, personal, ganancias y finanzas.',
                'keywords' => 'reporte ventas ganancias finanzas por moneda exportar período sucursal clientes en riesgo recurrentes compras cuentas por pagar vencidas proveedor excel descargar hoja de cálculo',
                'web' => ['where' => 'Reportes', 'route' => 'reports.index', 'steps' => [
                    'Elige la pestaña del reporte y el período (hoy, semana, mes o fechas).',
                    'Filtra por sucursal si corresponde.',
                    'Finanzas › «Por moneda» muestra cuánto dinero hay en cada moneda y dónde está.',
                    'Clientes › «Clientes en riesgo» lista a los clientes frecuentes que no vienen hace más de 60 días, con su teléfono, para invitarlos a volver.',
                    'Compras › «Cuentas por pagar» y «Cuentas vencidas» muestran cuánto se debe a cada proveedor y qué urge pagar.',
                    'El botón «Excel» baja el reporte que estás viendo (con sus fechas y sucursal): una hoja de resumen y una por cada tabla, listas para sumar, ordenar y filtrar.',
                ]],
                'app' => ['where' => 'Menú › Reportes', 'steps' => [
                    'Toca un reporte y elige el período.',
                    'En «Clientes en riesgo» toca a un cliente para llamarle o escribirle por WhatsApp con el mensaje listo.',
                    'El botón de descarga (arriba) baja el reporte en Excel: se abre el navegador y el archivo queda en Descargas.',
                ]],
                'tips' => ['Solo ves los reportes de los módulos que puedes usar.'],
                'req' => ['any' => ['reports.view']],
            ],

            // ───────────── Equipo ─────────────
            [
                'id' => 'personal-alta', 'module' => 'personal', 'title' => 'Registrar al personal',
                'summary' => 'Fichas del equipo y su acceso al sistema.',
                'keywords' => 'personal empleado ficha usuario acceso cargo sucursal',
                'web' => ['where' => 'Configuración › Personal', 'route' => 'personal.index', 'steps' => [
                    'Crea la ficha con nombre, cargo y sucursal.',
                    'Activa «Crear acceso al sistema» si va a entrar a Glamora: el cargo define lo que puede ver.',
                ]],
                'req' => ['any' => ['personal.view']],
            ],
            [
                'id' => 'personal-cargos', 'module' => 'personal', 'title' => 'Cargos y permisos',
                'summary' => 'Qué puede ver y hacer cada cargo.',
                'keywords' => 'cargo rol permisos acceso',
                'web' => ['where' => 'Configuración › Cargos', 'route' => 'cargos.index', 'steps' => [
                    'Cada cargo (recepcionista, estilista, cajera…) tiene un rol con sus permisos.',
                    'Al asignar un cargo a una persona, recibe esos permisos.',
                ]],
                'req' => ['any' => ['cargos.view']],
            ],
            [
                'id' => 'personal-horarios', 'module' => 'personal', 'title' => 'Horarios del equipo',
                'summary' => 'Turnos de cada persona, con excepciones.',
                'keywords' => 'horario turno partido excepción feriado permiso',
                'web' => ['where' => 'Configuración › Horarios', 'route' => 'schedules.index', 'steps' => [
                    'Carga el horario semanal de cada persona (puede ser partido).',
                    'Agrega excepciones: feriados, permisos o días con otro horario.',
                    'La agenda usa estos horarios para avisar si una cita queda fuera.',
                ]],
                'app' => ['where' => 'Configuración › Horarios', 'steps' => [
                    'Consulta o edita el horario de cada persona.',
                ]],
                'req' => ['any' => ['schedules.view']],
            ],
            [
                'id' => 'personal-asistencia', 'module' => 'personal', 'title' => 'Asistencia del equipo',
                'summary' => 'Entradas, salidas, tardanzas y ausencias de todos.',
                'keywords' => 'asistencia equipo tardanza ausencia corrección',
                'web' => ['where' => 'Configuración › Asistencia', 'route' => 'attendance.index', 'steps' => [
                    'Ves quién marcó entrada hoy y quién falta.',
                    'Puedes marcar por alguien o corregir una marca, siempre con un motivo.',
                    'Elige una persona para ver su resumen del mes.',
                ]],
                'req' => ['any' => ['attendance.view']],
            ],

            // ───────────── Configuración ─────────────
            [
                'id' => 'config-empresa', 'module' => 'configuracion', 'title' => 'Datos del salón y sucursales',
                'summary' => 'Nombre, logo, contacto y sucursales.',
                'keywords' => 'mi empresa logo datos sucursal dirección',
                'web' => ['where' => 'Configuración › Mi empresa / Sucursales', 'route' => 'my-company.edit', 'steps' => [
                    'En Mi empresa cambia el nombre, logo y datos de contacto.',
                    'En Sucursales crea cada local; cada uno tiene su almacén.',
                ]],
                'app' => ['where' => 'Menú › Configuración', 'steps' => [
                    'Edita los datos del salón y sus sucursales.',
                ]],
                'req' => ['any' => ['my-company.view', 'branches.view']],
            ],
            [
                'id' => 'config-formas-pago', 'module' => 'configuracion', 'title' => 'Formas de pago',
                'summary' => 'Efectivo, transferencia, QR, tarjetas… y su moneda.',
                'keywords' => 'forma de pago efectivo qr transferencia tarjeta moneda cuenta destino',
                'web' => ['where' => 'Configuración › Formas de pago', 'route' => 'payment-methods.index', 'steps' => [
                    'Crea cada forma de pago que aceptas.',
                    'Si el dinero va a una cuenta (banco, billetera), elígela como cuenta destino.',
                    'Si el salón acepta otras monedas, cada forma tiene su moneda (por ejemplo, «Efectivo USD»).',
                ]],
                'app' => ['where' => 'Configuración › Formas de pago', 'steps' => [
                    'Revisa las formas de pago y, con permiso, edítalas.',
                ]],
                'req' => ['any' => ['payment-methods.view']],
            ],
            [
                'id' => 'config-preferencias', 'module' => 'configuracion', 'title' => 'Preferencias',
                'summary' => 'Impuestos, numeración de ventas, reglas de redondeo, cierre de caja y más.',
                'keywords' => 'preferencias impuesto iva numeración folio cierre de caja billetes redondeo decimales centavos medios enteros dividir pago mixto',
                'web' => ['where' => 'Configuración › Preferencias', 'route' => 'settings.edit', 'steps' => [
                    'Fija el impuesto, si va incluido en el precio y el formato del número de venta.',
                    'En «Reglas de redondeo» elige de cuánto en cuánto se escriben los montos: con centavos, de 5 en 5 centavos, con décimos, enteros y medios (2, 2.50, 3) o solo enteros.',
                    'Elige cómo se cuenta el efectivo al cerrar la caja (total o por billetes).',
                    'Enciende «Permitir dividir el pago» si cobras una venta con varias formas (por ejemplo, efectivo y QR).',
                    'Ajusta las opciones de comisiones y del ticket.',
                ]],
                'tips' => [
                    'La regla de redondeo se aplica al escribir precios del catálogo y montos en el punto de venta (web y app). Si un precio del catálogo no la cumple, la pantalla lo avisa: se sigue vendiendo, pero al editarlo hay que ajustarlo.',
                ],
                'req' => ['any' => ['settings.edit', 'settings.view']],
            ],

            // ───────────── Plataforma (super admin) ─────────────
            [
                'id' => 'plataforma-empresas', 'module' => 'plataforma', 'title' => 'Empresas, planes y suscripciones',
                'summary' => 'Alta de salones, su plan y su vigencia.',
                'keywords' => 'empresa plan suscripción periodo prueba días pago corregir vencimiento monedas usuarios roles super admin actividad último acceso inicio de sesión inactiva vence',
                'web' => ['where' => 'Plataforma', 'route' => 'companies.index', 'steps' => [
                    'Empresas: crea el salón con su país, moneda y monedas adicionales.',
                    'La lista muestra de cada salón su plan y cuándo vence, y su actividad con un semáforo: verde si se usó en los últimos 3 días, amarillo hasta 14 días, rojo si lleva más sin uso y gris si nunca se usó. Arriba, los atajos filtran por actividad y por suscripciones que vencen o vencieron.',
                    'Al abrir un salón ves su último uso (quién y si fue por web o app), el último inicio de sesión, el último registro, si usan la app, lo vendido y las citas del mes, los cupos del plan, el último pago y el último acceso de cada usuario.',
                    'Planes: define qué módulos y límites incluye cada plan.',
                    'Suscripciones: asigna el plan a cada empresa, su vencimiento y excepciones.',
                    'Los días de prueba se copian del plan al asignarlo: cambiar el plan después no toca las suscripciones que ya existen. Si un pago quedó cubriendo días de más (por ejemplo, se pagó durante la prueba y el mes empezó al terminarla), usa «Cambiar periodo» en el historial de pagos o en la ficha de la empresa: eliges desde y hasta (o «Desde la fecha de pago») y el vencimiento se ajusta solo; el cambio queda anotado en el pago.',
                    'Roles y Usuarios: permisos de cada rol y cuentas de acceso.',
                ]],
                'req' => ['super' => true],
            ],
            [
                'id' => 'plataforma-novedades', 'module' => 'plataforma', 'title' => 'Anunciar novedades a los salones',
                'summary' => 'Lo que aparece en la campanita de todas las empresas activas.',
                'keywords' => 'novedades actualizaciones anuncio campanita script versión',
                'web' => ['where' => 'Plataforma › Novedades', 'route' => 'system-updates.index', 'steps' => [
                    'Cada actualización trae su script .sql con la novedad (título y descripción): al ejecutarlo aparece en la campanita de todos.',
                    'Aquí puedes corregir el texto, ocultarla, programarla con una fecha futura o escribir una a mano.',
                    'En «Solo para quienes tienen el permiso» limita quién la ve (p. ej. reports.view para una mejora de reportes).',
                    'En la descripción, una línea en blanco separa párrafos y las líneas que empiezan con «- » son viñetas.',
                ]],
                'req' => ['super' => true],
            ],
            [
                'id' => 'plataforma-datos-prueba', 'module' => 'plataforma', 'title' => 'Generar datos de prueba en una empresa demo',
                'summary' => 'Ventas, citas, compras, gastos y clientes de ejemplo para mostrar o probar el sistema.',
                'keywords' => 'datos de prueba demo demostración generar ventas citas compras gastos clientes lote borrar',
                'web' => ['where' => 'Plataforma › Datos de prueba', 'route' => 'demo-data.index', 'steps' => [
                    'Primero marca la empresa como demo: elígela y escribe su nombre para confirmar. Solo en empresas demo se puede generar; nunca marques un salón real.',
                    'Elige el rango de fechas y qué generar (todo o por separado) con la cantidad de cada cosa en el rango.',
                    'Si la empresa está vacía, marca «Catálogo base»: crea servicios, productos con stock, personal, proveedores y una caja.',
                    'Todo pasa por la lógica real: las ventas descuentan stock y generan comisiones y pagos con un profesional al azar en cada línea; las citas pasadas quedan atendidas y cobradas, canceladas o sin asistencia; las compras suman stock; los gastos salen de la caja del día. Cada día abre y cierra su turno de caja.',
                    'Cada generación queda como un lote. «Borrar» quita todo lo del lote y restaura el stock y los costos, sin tocar lo demás.',
                ]],
                'tips' => ['Si el salón demo registró algo a mano usando datos de un lote (p. ej. una venta a un cliente de prueba), primero borra eso: el lote no se borra a medias.'],
                'req' => ['super' => true],
            ],
        ];
    }
}
