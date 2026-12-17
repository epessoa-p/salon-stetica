<?php

namespace App\Services\DemoData;

use App\Models\Appointment;
use App\Models\Caja;
use App\Models\CashSession;
use App\Models\Client;
use App\Models\Company;
use App\Models\DemoBatch;
use App\Models\ExpenseCategory;
use App\Models\FinancialAccount;
use App\Models\PaymentMethod;
use App\Models\Personal;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\Service;
use App\Models\Supplier;
use App\Models\User;
use App\Services\AccountService;
use App\Services\CheckoutService;
use App\Services\ExpenseRegistrar;
use App\Services\PayableService;
use App\Services\SaleRecorder;
use App\Services\StockService;
use App\Support\Tenancy;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Genera datos de prueba en una empresa demo pasando por la lógica real del
 * sistema: cada venta descuenta stock, genera comisiones, puntos y pagos; cada
 * compra suma stock; cada gasto sale de la caja del día.
 *
 * Todo ocurre «en su fecha»: el reloj se mueve (Carbon::setTestNow) al momento
 * de cada operación, así fechas de venta, movimientos de stock, comisiones y
 * caja quedan como si se hubieran hecho ese día. Los eventos se procesan en
 * orden cronológico (las compras llegan antes que las ventas que las usan) y
 * cada día con ventas o gastos abre y cierra su turno de caja.
 *
 * Lo generado queda anotado en un lote (BatchRecorder) para poder borrarlo.
 */
class Generator
{
    /** tipo => [nombre, ícono, cantidad sugerida, máximo, descripción]. */
    public const KINDS = [
        'catalog'      => ['Catálogo base', 'bi-box2-heart', 1, 1, 'Si faltan, crea servicios, productos con stock, personal, proveedores y una caja. No toca lo que ya existe.'],
        'clients'      => ['Clientes', 'bi-person-plus', 20, 300, 'Clientes nuevos con nombre, teléfono, cumpleaños y cómo nos conocieron.'],
        'appointments' => ['Citas', 'bi-calendar-check', 40, 400, 'Cliente, servicio y profesional al azar. Las pasadas quedan atendidas y cobradas (con su venta), canceladas o sin asistencia; las futuras, pendientes o confirmadas.'],
        'sales'        => ['Ventas', 'bi-receipt', 60, 500, 'De mostrador: 1 a 3 servicios o productos con stock, un profesional al azar en cada línea, forma de pago al azar y a veces propina.'],
        'purchases'    => ['Compras', 'bi-truck', 6, 100, 'Órdenes recibidas de un proveedor al azar: suman stock. Al contado se pagan desde la caja del día; a crédito quedan como cuenta por pagar.'],
        'expenses'     => ['Gastos', 'bi-arrow-up-circle', 10, 200, 'Gastos del día (insumos, servicios básicos, transporte…) pagados desde la caja.'],
    ];

    /** Tipos que no pueden tener fecha futura. */
    protected const PAST_ONLY = ['sales', 'purchases', 'expenses'];

    /** Máximo de días del rango. */
    public const MAX_DAYS = 366;

    protected Company $company;
    protected int $companyId;
    protected User $operator;
    protected Collection $services;
    protected Collection $products;
    protected Collection $personals;
    protected Collection $suppliers;
    protected Collection $cajas;
    protected array $clientIds = [];
    protected array $methods = [];
    protected array $created = [];
    protected array $skipped = [];
    /** Turnos de caja abiertos por el lote: "fecha|caja" => id. */
    protected array $sessions = [];
    /** Cajas con un turno abierto que no es del lote: caja => id (solo se usan para hoy). */
    protected array $foreignOpen = [];

    public function __construct(
        protected BatchRecorder $recorder,
        protected CheckoutService $checkout,
        protected SaleRecorder $sales,
        protected StockService $stock,
        protected AccountService $accounts,
        protected PayableService $payables,
        protected ExpenseRegistrar $expenses,
    ) {
    }

    /** Qué tiene la empresa para generar cada tipo y qué falta. */
    public static function readiness(Company $company): array
    {
        $id = $company->id;
        $count = fn (string $model, ?callable $scope = null) => tap($model::withoutGlobalScopes()->where('company_id', $id)->whereNull('deleted_at'), fn ($q) => $scope ? $scope($q) : null)->count();

        $data = [
            'services'  => $count(Service::class, fn ($q) => $q->where('active', true)->where('price', '>', 0)),
            'products'  => $count(Product::class, fn ($q) => $q->where('active', true)),
            'personals' => $count(Personal::class, fn ($q) => $q->where('active', true)),
            'clients'   => $count(Client::class, fn ($q) => $q->where('active', true)),
            'suppliers' => $count(Supplier::class, fn ($q) => $q->where('active', true)),
            'cajas'     => $count(Caja::class, fn ($q) => $q->where('active', true)),
        ];

        $warn = [];
        if (!$data['services']) {
            $warn['appointments'] = $warn['sales'] = 'No tiene servicios activos con precio.';
        }
        if (!$data['personals']) {
            $warn['sales'] = ($warn['sales'] ?? '') . ' No tiene personal activo: las ventas y citas quedarán sin profesional.';
        }
        if (!$data['clients']) {
            $warn['appointments'] = ($warn['appointments'] ?? '') . ' No tiene clientes: genera también clientes.';
        }
        if (!$data['suppliers'] || !$data['products']) {
            $warn['purchases'] = 'Necesita proveedores y productos activos.';
        }
        if (!$data['cajas']) {
            $warn['expenses'] = 'No tiene cajas: los gastos se pagan desde una cuenta con saldo (si hay).';
        }

        return ['counts' => $data, 'warnings' => array_map('trim', $warn)];
    }

    /**
     * Genera el lote. $counts: tipo => cantidad (0 = no generar).
     *
     * @throws DomainException
     */
    public function generate(Company $company, Carbon $from, Carbon $to, array $counts, User $actor): DemoBatch
    {
        if (!$company->is_demo) {
            throw new DomainException('Solo se generan datos en empresas marcadas como demo.');
        }
        $counts = array_filter(array_map('intval', array_intersect_key($counts, self::KINDS)));
        if (!$counts) {
            throw new DomainException('Elige al menos un tipo de dato y su cantidad.');
        }

        $tenancy = app(Tenancy::class);
        $prevTenant = $tenancy->id();
        $prevUser = auth()->user();
        @set_time_limit(600);

        try {
            $tenancy->set($company->id); // también pone la hora del salón
            $this->boot($company, $actor);

            $from = Carbon::parse($from->toDateString())->startOfDay();
            $to = Carbon::parse($to->toDateString())->endOfDay();
            $events = $this->plan($from, $to, $counts);

            return DB::transaction(function () use ($company, $from, $to, $counts, $actor, $events) {
                $batch = DemoBatch::create([
                    'company_id' => $company->id, 'date_from' => $from->toDateString(), 'date_to' => $to->toDateString(),
                    'options' => $counts, 'created_by' => $actor->id,
                ]);

                $this->recorder->start();
                try {
                    if (!empty($counts['catalog'])) {
                        Carbon::setTestNow($from->copy()->setTime(7, 30));
                        DB::transaction(fn () => $this->makeCatalog());
                        $this->loadCatalog();
                    }
                    $this->run($events);
                    $this->closeSessions(null);
                } finally {
                    Carbon::setTestNow();
                    $this->recorder->stop();
                }

                $records = $this->recorder->persist($batch);
                $batch->update(['summary' => ['created' => $this->created, 'skipped' => $this->skipped], 'records_count' => $records]);

                return $batch;
            });
        } finally {
            Carbon::setTestNow();
            $prevUser ? auth()->setUser($prevUser) : null;
            $tenancy->set($prevTenant);
        }
    }

    // ------------------------------------------------------------------
    // Preparación
    // ------------------------------------------------------------------

    protected function boot(Company $company, User $actor): void
    {
        $this->company = $company;
        $this->companyId = $id = $company->id;
        $this->created = $this->skipped = $this->sessions = $this->foreignOpen = [];

        // Opera como el administrador del salón (así «vendido por» y permisos son los de un usuario real).
        $adminRole = \App\Models\Role::where('slug', 'admin')->value('id');
        $this->operator = $company->users()->wherePivot('role_id', $adminRole)->orderBy('users.id')->first()
            ?? $company->users()->orderBy('users.id')->first()
            ?? $actor;
        auth()->setUser($this->operator);
        $this->loadCatalog();
        ExpenseCategory::ensureDefaults($id);
    }

    /** Lo que la empresa tiene para vender, atender y comprar. */
    protected function loadCatalog(): void
    {
        $id = $this->companyId;
        $this->foreignOpen = [];
        $q = fn (string $model) => $model::withoutGlobalScopes()->where('company_id', $id)->whereNull('deleted_at')->where('active', true);
        $this->services = $q(Service::class)->where('price', '>', 0)->get(['id', 'name', 'price', 'duration_minutes']);
        $this->products = $q(Product::class)->get(['id', 'name', 'price', 'cost']);
        $this->personals = $q(Personal::class)->get(['id', 'full_name', 'branch_id']);
        $this->suppliers = $q(Supplier::class)->get(['id', 'name']);
        $this->cajas = $q(Caja::class)->get(['id', 'branch_id', 'name']);
        $this->clientIds = $q(Client::class)->pluck('id')->all();
        // Formas de pago en la moneda del salón (las de otra moneda piden tipo de cambio).
        $this->methods = array_keys(PaymentMethod::optionsFor($id));

        foreach ($this->cajas as $caja) {
            $open = CashSession::where('cash_register_id', $caja->id)->where('status', 'open')->value('id');
            if ($open) {
                $this->foreignOpen[$caja->id] = $open;
            }
        }
    }

    /** Lista de eventos [momento, tipo] en orden cronológico. */
    protected function plan(Carbon $from, Carbon $to, array $counts): array
    {
        $now = now();
        $events = [];
        foreach ($counts as $kind => $n) {
            if ($kind === 'catalog') {
                continue;
            }
            $n = min($n, self::KINDS[$kind][3]);
            $end = in_array($kind, self::PAST_ONLY, true) ? $to->copy()->min($now) : $to->copy();
            if ($end->lt($from)) {
                $this->skip($kind, 'El rango está en el futuro: solo las citas pueden tener fecha futura.', $n);
                continue;
            }
            for ($i = 0; $i < $n; $i++) {
                $at = $this->randomMoment($from, $end, $kind === 'clients' ? [8 * 60, 20 * 60] : [9 * 60, 19 * 60]);
                if ($at) {
                    $events[] = [$at, $kind];
                } else {
                    $this->skip($kind, 'No quedan horarios en el rango (hoy ya pasó el horario de atención).');
                }
            }
        }
        usort($events, fn ($a, $b) => $a[0] <=> $b[0]);

        return $events;
    }

    /** Un momento al azar dentro del rango y del horario [min, max] en minutos, en múltiplos de 5. */
    protected function randomMoment(Carbon $from, Carbon $end, array $hours): ?Carbon
    {
        $days = (int) $from->copy()->startOfDay()->diffInDays($end->copy()->startOfDay());
        for ($try = 0; $try < 8; $try++) {
            $day = $from->copy()->startOfDay()->addDays(random_int(0, $days));
            $at = $day->copy()->addMinutes(intdiv(random_int($hours[0], $hours[1]), 5) * 5);
            if ($at->betweenIncluded($from, $end)) {
                return $at;
            }
        }

        return null;
    }

    // ------------------------------------------------------------------
    // Ejecución
    // ------------------------------------------------------------------

    protected function run(array $events): void
    {
        $day = null;
        foreach ($events as [$at, $kind]) {
            // Cambio de día: se cierran los turnos de caja del día anterior.
            if ($day && $day !== $at->toDateString()) {
                $this->closeSessions($day);
            }
            $day = $at->toDateString();

            Carbon::setTestNow($at);
            $mark = $this->recorder->mark();
            try {
                $done = DB::transaction(fn () => match ($kind) {
                    'clients'      => $this->makeClient(),
                    'appointments' => $this->makeAppointment($at),
                    'sales'        => $this->makeSale(),
                    'purchases'    => $this->makePurchase(),
                    'expenses'     => $this->makeExpense(),
                });
                if ($done) {
                    $this->created[$kind] = ($this->created[$kind] ?? 0) + 1;
                }
            } catch (ValidationException $e) {
                $this->recorder->rollbackTo($mark);
                $this->skip($kind, collect($e->errors())->flatten()->first() ?? 'Datos no válidos.');
            } catch (DomainException $e) {
                $this->recorder->rollbackTo($mark);
                $this->skip($kind, $e->getMessage());
            } catch (\Illuminate\Database\QueryException $e) {
                // Un error de base en una operación no tumba el lote: se omite y se informa.
                $this->recorder->rollbackTo($mark);
                \Illuminate\Support\Facades\Log::warning('Datos de prueba: operación omitida', ['kind' => $kind, 'error' => $e->getMessage()]);
                $this->skip($kind, 'Error de base de datos (ver el log).');
            }
        }
    }

    protected function skip(string $kind, string $reason, int $n = 1): void
    {
        $this->skipped[$kind][$reason] = ($this->skipped[$kind][$reason] ?? 0) + $n;
    }

    protected function pick(Collection|array $items)
    {
        $items = $items instanceof Collection ? $items->values() : array_values($items);
        $n = count($items);

        return $n ? $items[random_int(0, $n - 1)] : null;
    }

    protected function chance(int $percent): bool
    {
        return random_int(1, 100) <= $percent;
    }

    // ------------------------------------------------------------------
    // Catálogo base (solo lo que falta)
    // ------------------------------------------------------------------

    protected const CATALOG_SERVICES = [
        ['CORTE DE CABELLO DAMA', 60, 45], ['CORTE CABALLERO', 35, 30], ['TINTE COMPLETO', 180, 120], ['MANICURE', 50, 45],
        ['PEDICURE', 70, 60], ['EXTENSIÓN DE PESTAÑAS', 150, 90], ['ALISADO', 350, 180], ['PEINADO DE EVENTO', 120, 60],
        ['LIMPIEZA FACIAL', 140, 60], ['DEPILACIÓN DE CEJAS', 30, 15],
    ];
    protected const CATALOG_PRODUCTS = [
        ['SHAMPOO PROFESIONAL 500ML', 85, 45], ['ACONDICIONADOR 500ML', 80, 42], ['ESMALTE DE UÑAS', 25, 12],
        ['CREMA HIDRATANTE', 95, 50], ['ACEITE DE ARGÁN', 120, 65], ['MASCARILLA CAPILAR', 110, 58],
    ];
    protected const CATALOG_STAFF = ['MARÍA FERNANDA ROJAS', 'CAMILA VARGAS', 'LUCÍA MAMANI', 'DANIELA FLORES'];
    protected const CATALOG_SUPPLIERS = ['DISTRIBUIDORA BELLEZA TOTAL', 'IMPORTADORA PROFESIONAL HAIR', 'COSMÉTICOS DEL SUR'];

    protected function makeCatalog(): void
    {
        $id = $this->companyId;
        $made = 0;
        $exists = fn (string $model) => $model::withoutGlobalScopes()->where('company_id', $id)->whereNull('deleted_at')->where('active', true)->exists();

        if (!$exists(Service::class)) {
            foreach (self::CATALOG_SERVICES as [$name, $price, $minutes]) {
                Service::create(['company_id' => $id, 'name' => $name, 'price' => $price, 'duration_minutes' => $minutes, 'commission_percent' => 10, 'active' => true, 'created_by' => $this->operator->id]);
                $made++;
            }
        }

        $branch = \App\Models\Branch::withoutGlobalScopes()->where('company_id', $id)->whereNull('deleted_at')->orderBy('id')->first();
        if (!$exists(Product::class)) {
            $warehouse = $this->stock->defaultWarehouse($id);
            foreach (self::CATALOG_PRODUCTS as $i => [$name, $price, $cost]) {
                $product = Product::create(['company_id' => $id, 'name' => $name, 'sku' => 'DEMO-' . str_pad((string) ($i + 1), 3, '0', STR_PAD_LEFT) . '-' . $id,
                    'unit' => 'unidad', 'price' => $price, 'cost' => $cost, 'min_stock' => 3, 'current_stock' => 0, 'active' => true]);
                if ($warehouse) {
                    $this->stock->setTo($product->id, random_int(15, 30), $id, $warehouse, 'Inventario inicial (datos de prueba)', $cost);
                }
                $made++;
            }
        }

        if (!$exists(Personal::class)) {
            $cargo = \App\Models\Cargo::withoutGlobalScopes()->where('company_id', $id)->where('name', 'ESTILISTA')->first()
                ?? \App\Models\Cargo::create(['company_id' => $id, 'role_id' => \App\Models\Role::where('slug', 'employee')->value('id'), 'name' => 'ESTILISTA', 'active' => true]);
            foreach (self::CATALOG_STAFF as $name) {
                Personal::create(['company_id' => $id, 'cargo_id' => $cargo->id, 'branch_id' => $branch?->id, 'full_name' => $name,
                    'phone' => '7' . random_int(1000000, 9999999), 'hire_date' => today()->subMonths(random_int(2, 24))->toDateString(), 'active' => true]);
                $made++;
            }
        }

        if (!$exists(Supplier::class)) {
            foreach (self::CATALOG_SUPPLIERS as $name) {
                Supplier::create(['company_id' => $id, 'name' => $name, 'phone' => '7' . random_int(1000000, 9999999), 'active' => true, 'created_by' => $this->operator->id]);
                $made++;
            }
        }

        if ($branch && !$exists(Caja::class)) {
            Caja::create(['company_id' => $id, 'branch_id' => $branch->id, 'name' => 'CAJA PRINCIPAL', 'code' => 'CAJA-01', 'active' => true, 'created_by' => $this->operator->id]);
            $made++;
        }

        if ($made) {
            $this->created['catalog'] = $made;
        } else {
            $this->skip('catalog', 'Ya tenía catálogo: no se agregó nada.');
        }
    }

    // ------------------------------------------------------------------
    // Clientes
    // ------------------------------------------------------------------

    protected const FIRST_F = ['MARÍA', 'ANA', 'LUCÍA', 'SOFÍA', 'VALERIA', 'CAMILA', 'DANIELA', 'GABRIELA', 'PAOLA', 'CAROLINA', 'FERNANDA', 'ANDREA', 'NATALIA', 'JIMENA', 'ROCÍO', 'PATRICIA', 'SILVIA', 'MÓNICA', 'XIMENA', 'ALEJANDRA', 'VANESSA', 'KARLA', 'LORENA', 'ROSA'];
    protected const FIRST_M = ['JUAN', 'CARLOS', 'LUIS', 'JORGE', 'DIEGO', 'MIGUEL', 'ANDRÉS', 'RODRIGO', 'MARCO', 'SERGIO'];
    protected const LAST = ['GARCÍA', 'MAMANI', 'QUISPE', 'FLORES', 'ROJAS', 'VARGAS', 'GUTIÉRREZ', 'LÓPEZ', 'CHOQUE', 'MENDOZA', 'FERNÁNDEZ', 'PÉREZ', 'SÁNCHEZ', 'TORREZ', 'MORALES', 'CRUZ', 'ÁLVAREZ', 'RAMOS', 'SUÁREZ', 'ROMERO', 'VACA', 'AGUILAR', 'CASTRO', 'SALAZAR'];
    protected const SOURCES = ['INSTAGRAM', 'FACEBOOK', 'RECOMENDACIÓN', 'WHATSAPP', 'PASÓ POR EL LOCAL', 'TIKTOK', null];

    protected function makeClient(): bool
    {
        $woman = $this->chance(85);
        $client = Client::create([
            'company_id' => $this->companyId,
            'full_name'  => $this->pick($woman ? self::FIRST_F : self::FIRST_M) . ' ' . $this->pick(self::LAST) . ' ' . $this->pick(self::LAST),
            'phone'      => (string) random_int(6, 7) . str_pad((string) random_int(0, 9999999), 7, '0', STR_PAD_LEFT),
            'gender'     => $woman ? 'F' : 'M',
            'birthdate'  => today()->subYears(random_int(18, 60))->subDays(random_int(0, 364))->toDateString(),
            'source'     => $this->pick(self::SOURCES),
            'active'     => true,
            'created_by' => $this->operator->id,
        ]);
        $this->clientIds[] = $client->id;

        return true;
    }

    // ------------------------------------------------------------------
    // Citas
    // ------------------------------------------------------------------

    protected function makeAppointment(Carbon $at): bool
    {
        if ($this->services->isEmpty()) {
            throw new DomainException('La empresa no tiene servicios activos con precio.');
        }
        if (!$this->clientIds) {
            throw new DomainException('La empresa no tiene clientes (genera también clientes).');
        }

        $service = $this->pick($this->services);
        $minutes = max(15, (int) ($service->duration_minutes ?: 60));
        // Que la cita termine dentro del horario.
        $start = $at->copy()->setTime(min($at->hour, 18), intdiv($at->minute, 15) * 15);

        // Un profesional libre a esa hora (hasta 6 intentos).
        $personal = null;
        for ($try = 0; $try < 6; $try++) {
            $candidate = $this->pick($this->personals);
            $end = $start->copy()->addMinutes($minutes);
            $busy = $candidate && Appointment::withoutGlobalScopes()->where('company_id', $this->companyId)
                ->where('personal_id', $candidate->id)->whereNull('deleted_at')->whereNotIn('status', ['cancelada', 'no_show'])
                ->where('starts_at', '<', $end)->where('ends_at', '>', $start)->exists();
            if (!$busy) {
                $personal = $candidate;
                break;
            }
            $start = $start->copy()->addMinutes(30 * random_int(1, 4))->min($at->copy()->setTime(18, 30));
        }
        if ($this->personals->isNotEmpty() && !$personal) {
            throw new DomainException('El personal ya tenía citas a esa hora.');
        }
        $end = $start->copy()->addMinutes($minutes);
        $past = $end->lte($this->realNow());

        // La cita se agenda antes de que ocurra (de 2 horas a 5 días antes).
        Carbon::setTestNow($start->copy()->subMinutes(random_int(120, 5 * 24 * 60))->min($this->realNow()));
        $status = $past
            ? ($this->chance(75) ? 'confirmada' : ($this->chance(50) ? 'cancelada' : 'no_show'))
            : ($this->chance(55) ? 'confirmada' : 'pendiente');

        $appointment = Appointment::create([
            'company_id'  => $this->companyId,
            'branch_id'   => $personal?->branch_id,
            'client_id'   => $this->pick($this->clientIds),
            'personal_id' => $personal?->id,
            'service_id'  => $service->id,
            'starts_at'   => $start,
            'ends_at'     => $end,
            'status'      => $status,
            'price'       => $service->price,
            'created_by'  => $this->operator->id,
        ]);

        // Atendida: se cobra al terminar, con su venta (queda «completada»).
        if ($past && $status === 'confirmada') {
            Carbon::setTestNow($end->copy()->addMinutes(random_int(0, 20))->min($this->realNow()));
            $this->charge([[
                'service_id' => $service->id, 'quantity' => 1, 'unit_price' => (float) $service->price, 'personal_id' => $personal?->id,
            ]], $appointment->client_id, [$appointment->id], $personal?->branch_id);
            $this->created['appointment_sales'] = ($this->created['appointment_sales'] ?? 0) + 1;
        }

        return true;
    }

    // ------------------------------------------------------------------
    // Ventas
    // ------------------------------------------------------------------

    protected function makeSale(): bool
    {
        $branchId = null;
        $sessionId = $this->sessionFor(now(), $branchId);
        $warehouse = $this->stock->warehouseFor($this->companyId, $branchId);
        $stock = $this->products->isNotEmpty() ? $this->stock->available($this->products->pluck('id')->all(), $this->companyId, $warehouse) : [];

        $lines = [];
        $n = $this->chance(55) ? 1 : ($this->chance(65) ? 2 : 3);
        for ($i = 0; $i < $n; $i++) {
            $withStock = $this->products->filter(fn ($p) => ($stock[$p->id] ?? 0) >= 1 && (float) $p->price > 0);
            if ($withStock->isNotEmpty() && ($this->services->isEmpty() || $this->chance(25))) {
                $product = $this->pick($withStock);
                $stock[$product->id] -= 1;
                $lines[] = ['product_id' => $product->id, 'quantity' => 1, 'unit_price' => (float) $product->price, 'personal_id' => $this->pick($this->personals)?->id];
            } elseif ($this->services->isNotEmpty()) {
                $service = $this->pick($this->services);
                $lines[] = ['service_id' => $service->id, 'quantity' => 1, 'unit_price' => (float) $service->price, 'personal_id' => $this->pick($this->personals)?->id];
            }
        }
        if (!$lines) {
            throw new DomainException('No hay servicios ni productos con stock para vender.');
        }

        $client = $this->clientIds && $this->chance(70) ? $this->pick($this->clientIds) : null;
        $this->charge($lines, $client, [], $branchId, $sessionId);

        return true;
    }

    /** Cobra unas líneas con la lógica real del punto de venta. */
    protected function charge(array $lines, ?int $clientId, array $appointmentIds, ?int $branchId, ?int $sessionId = null): void
    {
        $sessionId ??= $this->sessionFor(now(), $branchId);
        $validated = [
            'client_id'       => $clientId,
            'personal_id'     => $lines[0]['personal_id'] ?? null,
            'branch_id'       => $branchId,
            'cash_session_id' => $sessionId,
            'payment_method'  => $this->pick($this->methods) ?? 'efectivo',
            'items'           => $lines,
            'tip'             => $this->chance(12) ? (float) (random_int(1, 4) * 5) : 0,
            'appointment_ids' => $appointmentIds,
        ];

        $quote = $this->checkout->quote($validated, $this->company);
        if ($quote['errors']) {
            throw new DomainException($quote['errors'][0]);
        }
        $this->sales->record($validated, $quote, $this->companyId);
    }

    // ------------------------------------------------------------------
    // Compras
    // ------------------------------------------------------------------

    protected function makePurchase(): bool
    {
        if ($this->suppliers->isEmpty() || $this->products->isEmpty()) {
            throw new DomainException('Necesita proveedores y productos activos.');
        }

        $lines = [];
        foreach ($this->products->shuffle()->take(random_int(1, min(4, $this->products->count()))) as $product) {
            $cost = (float) $product->cost > 0 ? (float) $product->cost : round((float) $product->price * 0.5, 2);
            if ($cost <= 0) {
                continue;
            }
            $qty = random_int(3, 12);
            $lines[] = ['product_id' => $product->id, 'quantity' => $qty, 'unit_cost' => $cost, 'total' => round($qty * $cost, 2)];
        }
        if (!$lines) {
            throw new DomainException('Los productos no tienen costo ni precio.');
        }
        $total = round(array_sum(array_column($lines, 'total')), 2);

        // Al contado se paga desde la caja del día (o una cuenta con saldo); si no hay de dónde, va a crédito.
        $branchId = null;
        $sessionId = $this->chance(70) ? $this->sessionFor(now(), $branchId) : null;
        $accountId = $sessionId ? null : $this->accountWith($total);
        $credit = !$sessionId && !$accountId;
        $supplier = $this->pick($this->suppliers);

        $order = PurchaseOrder::create([
            'company_id'   => $this->companyId,
            'supplier_id'  => $supplier->id,
            'entry_number' => 'OC-' . str_pad((string) (PurchaseOrder::withTrashed()->where('company_id', $this->companyId)->count() + 1), 6, '0', STR_PAD_LEFT),
            'entry_date'   => now(),
            'status'       => 'pendiente',
            'payment_type' => $credit ? 'credito' : 'contado',
            'credit_days'  => $credit ? $this->pick([15, 30]) : null,
            'total'        => $total,
            'created_by'   => $this->operator->id,
        ]);
        foreach ($lines as $line) {
            $order->items()->create($line);
        }

        // Recepción (como PurchaseOrderController::receive).
        $warehouseId = $this->stock->warehouseFor($this->companyId, $branchId);
        foreach ($order->items()->with('product')->get() as $item) {
            $item->product?->update(['cost' => $item->unit_cost]);
            $this->stock->move($item->product_id, (float) $item->quantity, 'entrada', $this->companyId, $order->entry_number, 'Recepción OC ' . $order->entry_number, warehouseId: $warehouseId);
        }
        $order->update(['status' => 'recibida', 'warehouse_id' => $warehouseId]);

        if ($credit) {
            $this->payables->createFromOrder($order);
        } else {
            $movement = $this->accounts->spend($this->companyId, $sessionId, $accountId, [
                'amount'              => $total,
                'concept'             => 'Compra ' . $order->entry_number . ' · ' . $supplier->name,
                'category'            => 'Pago a proveedores',
                'expense_category_id' => ExpenseCategory::defaultFor($this->companyId, 'proveedor')->id,
                'movement_date'       => today(),
                'payment_method'      => $this->methods[0] ?? 'efectivo',
                'reference'           => $order->entry_number,
                'supplier_id'         => $supplier->id,
            ]);
            $order->update(['cash_movement_id' => $movement->id]);
        }

        return true;
    }

    // ------------------------------------------------------------------
    // Gastos
    // ------------------------------------------------------------------

    protected const EXPENSE_CONCEPTS = [
        'INSUMOS DE LIMPIEZA', 'CAFÉ, AZÚCAR Y AGUA', 'TOALLAS DESECHABLES', 'REPARACIÓN DE SECADOR', 'MATERIAL DE ESCRITORIO',
        'PUBLICIDAD EN REDES', 'ENVÍO DE PEDIDO', 'TAXI POR INSUMOS', 'BOLSAS Y EMPAQUES', 'FOCOS Y ENCHUFES', 'ALMUERZO DEL EQUIPO',
    ];

    protected function makeExpense(): bool
    {
        $categories = ExpenseCategory::forCompany($this->companyId)->where('active', true)
            ->where('name', '!=', ExpenseCategory::COMMISSIONS)
            ->when($this->suppliers->isEmpty(), fn ($q) => $q->where('payee', '!=', 'proveedor'))
            ->when($this->personals->isEmpty(), fn ($q) => $q->where('payee', '!=', 'personal'))
            ->get();
        $category = $this->pick($categories);
        if (!$category) {
            throw new DomainException('La empresa no tiene categorías de gasto.');
        }

        $amount = match (true) {
            $category->payee === 'personal'  => random_int(10, 60) * 10,
            $category->payee === 'proveedor' => random_int(5, 40) * 10,
            (bool) $category->recurring      => random_int(8, 60) * 5,
            default                          => random_int(3, 60) * 5,
        };

        $branchId = null;
        $sessionId = $this->sessionFor(now(), $branchId);
        $accountId = $sessionId ? null : $this->accountWith($amount);
        if (!$sessionId && !$accountId) {
            throw new DomainException('No hay caja ni cuenta con saldo para pagar el gasto.');
        }

        $personal = $category->payee === 'personal' ? $this->pick($this->personals) : null;
        $supplier = $category->payee === 'proveedor' ? $this->pick($this->suppliers) : null;
        $concept = match ($category->payee) {
            'personal'  => 'ADELANTO A ' . $personal->full_name,
            'proveedor' => 'PAGO A ' . $supplier->name,
            default     => $category->recurring ? $category->name . ' ' . mb_strtoupper(now()->locale('es')->translatedFormat('F Y')) : $this->pick(self::EXPENSE_CONCEPTS),
        };

        $request = Request::create('/', 'POST', array_filter([
            'expense_category_id'  => $category->id,
            'concept'              => $concept,
            'amount'               => $amount,
            'movement_date'        => today()->toDateString(),
            'personal_id'          => $personal?->id,
            'supplier_id'          => $supplier?->id,
            'branch_id'            => $branchId,
            'cash_session_id'      => $sessionId,
            'financial_account_id' => $accountId,
        ], fn ($v) => $v !== null));
        $this->expenses->register($request, $this->companyId);

        return true;
    }

    // ------------------------------------------------------------------
    // Caja y cuentas
    // ------------------------------------------------------------------

    /**
     * Turno de caja del día para una caja al azar: lo abre el lote a primera hora
     * (y lo cierra al pasar al día siguiente). Hoy, si la caja ya tiene un turno
     * abierto que no es del lote, se usa ese. Devuelve null si no hay cajas.
     */
    protected function sessionFor(Carbon $at, ?int &$branchId): ?int
    {
        $caja = $this->pick($this->cajas);
        if (!$caja) {
            return null;
        }
        $branchId = $caja->branch_id;
        $day = $at->toDateString();

        if (isset($this->foreignOpen[$caja->id])) {
            // Esa caja ya tiene un turno abierto (real): solo se usa para hoy; otro día, sin caja.
            return $day === $this->realNow()->toDateString() ? $this->foreignOpen[$caja->id] : null;
        }

        $key = $day . '|' . $caja->id;
        if (!isset($this->sessions[$key])) {
            $back = now()->copy();
            Carbon::setTestNow($at->copy()->setTime(8, random_int(30, 55)));
            $session = CashSession::create([
                'cash_register_id' => $caja->id,
                'personal_id'      => $this->operator->personal?->id,
                'opening_amount'   => random_int(10, 30) * 10,
                'status'           => 'open',
                'opened_at'        => now(),
                'opened_by'        => $this->operator->id,
            ]);
            Carbon::setTestNow($back);
            $this->sessions[$key] = $session->id;
            $this->created['cash_sessions'] = ($this->created['cash_sessions'] ?? 0) + 1;
        }

        return $this->sessions[$key];
    }

    /**
     * Cierra los turnos que abrió el lote (con el arqueo exacto). $day null = todos
     * los de días anteriores a hoy; el de hoy queda abierto, como en un día real.
     */
    protected function closeSessions(?string $day): void
    {
        $today = $this->realNow()->toDateString();
        foreach ($this->sessions as $key => $id) {
            [$date] = explode('|', $key);
            if (($day !== null && $date !== $day) || $date >= $today) {
                continue;
            }
            Carbon::setTestNow(Carbon::parse($date)->setTime(20, random_int(0, 40)));
            $session = CashSession::find($id);
            if ($session && $session->isOpen()) {
                CashSession::closeWithCount($id, $session->expectedBalance(), null);
            }
            unset($this->sessions[$key]);
        }
    }

    /** Una cuenta activa con saldo suficiente (o null). */
    protected function accountWith(float $amount): ?int
    {
        return FinancialAccount::forCompany($this->companyId)->where('active', true)->whereNull('currency')->get()
            ->first(fn ($a) => $a->balance() >= $amount)?->id;
    }

    /** La hora real del salón (setTestNow mueve now()). */
    protected function realNow(): Carbon
    {
        $test = Carbon::getTestNow();
        Carbon::setTestNow();
        $now = now();
        Carbon::setTestNow($test);

        return $now;
    }
}
