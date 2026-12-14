<?php

namespace App\Http\Controllers\Sales;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\CashSession;
use App\Models\Client;
use App\Models\Combo;
use App\Models\Company;
use App\Models\CompanySetting;
use App\Models\MembershipPlan;
use App\Models\PaymentMethod;
use App\Models\Personal;
use App\Models\Product;
use App\Models\Quote;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\ServicePackage;
use App\Services\CheckoutService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Pantalla del punto de venta y sus consultas en vivo. El cobro en sí lo
 * hace SaleController::store(), con el mismo CheckoutService.
 */
class PosController extends Controller
{
    public function __construct(protected CheckoutService $checkout)
    {
    }

    public function index(Request $request)
    {
        $user = auth()->user();
        $company = $user->getCurrentCompany();
        if (!$company) {
            return view('sales.pos', ['noCompany' => true]);
        }

        $companyId = $company->id;
        $setting = CompanySetting::current($companyId);
        $sellsProducts = $company->planAllows('inventory');
        $sellsMemberships = $company->planAllows('loyalty');

        $categories = ServiceCategory::where('company_id', $companyId)->where('active', true)->orderBy('name')->get(['id', 'name']);
        $defaultBranch = app(\App\Services\BranchResolver::class)->defaultFor($companyId, $user->id);
        $catalog = $this->catalog($company, app(\App\Services\StockService::class)->warehouseFor($companyId, $defaultBranch));

        // Cajas donde puede cobrar (con la sucursal fija, solo las suyas), con su sucursal.
        $openSessions = app(\App\Services\BranchResolver::class)->openSessionsFor($companyId, $user->id);

        return view('sales.pos', [
            'noCompany'        => false,
            'setting'          => $setting,
            'catalog'          => $catalog,
            'categories'       => $categories,
            'sellsProducts'    => $sellsProducts,
            'sellsMemberships' => $sellsMemberships,
            // Con su sucursal: el POS avisa si atiende alguien de otra sucursal.
            'specialists'      => Personal::with(['branch' => fn ($q) => $q->withoutGlobalScopes()->select('id', 'name')])
                ->where('company_id', $companyId)->where('active', true)->orderBy('full_name')->get(['id', 'full_name', 'branch_id']),
            'defaultPrincipal' => Personal::where('company_id', $companyId)->where('user_id', $user->id)->value('id'),
            'paymentMethods'   => $this->paymentMethods($companyId),
            // Con la sucursal fija, solo la suya.
            'branches'         => Branch::where('company_id', $companyId)->where('active', true)
                ->when(\App\Support\BranchFilter::locked($companyId), fn ($q, $b) => $q->whereKey($b))->orderBy('name')->get(['id', 'name']),
            'defaultBranch'    => $defaultBranch,
            'multiBranch'      => Branch::where('company_id', $companyId)->where('active', true)->count() > 1,
            'defaultBranchName' => $defaultBranch ? Branch::withoutGlobalScopes()->whereKey($defaultBranch)->value('name') : null,
            'openSessions'     => $openSessions,
            'canCreateClient'  => $user->is_super_admin || $user->hasPermissionInCompany('clients.create', $company),
            'sellsOnCredit'    => $company->planAllows('finance'),
            'sellsCoupons'     => $company->planAllows('marketing'),
            'canQuote'         => $user->is_super_admin || $user->hasPermissionInCompany('quotes.create', $company),
            'fromQuote'        => $request->filled('quote') ? $this->fromQuote((int) $request->input('quote'), $companyId, $catalog) : null,
            'fromAppointment'  => $request->filled('appointment') ? self::fromAppointment((int) $request->input('appointment'), $companyId, $catalog) : null,
        ]);
    }

    /**
     * Lo que se puede vender según el plan: servicios, productos (inventario),
     * membresías (fidelización), combos y paquetes. Lo usa también la app.
     * Con $warehouseId el stock es el de ese almacén (si no, el total).
     */
    public function catalog(Company $company, ?int $warehouseId = null): Collection
    {
        $companyId = $company->id;
        $sellsProducts = $company->planAllows('inventory');
        $products = $sellsProducts ? Product::where('company_id', $companyId)->where('active', true)->orderBy('name')->get() : collect();
        $stock = app(\App\Services\StockService::class)->available($products->pluck('id')->all(), $companyId, $warehouseId);

        $catalog = Service::where('company_id', $companyId)->where('active', true)->orderBy('name')->get()
            ->map(fn ($s) => [
                'kind'        => 'service',
                'id'          => $s->id,
                'name'        => $s->name,
                'price'       => (float) $s->price,
                'duration'    => $s->duration_minutes,
                'category_id' => $s->service_category_id,
                'image'       => $s->image_url,
            ]);

        if ($sellsProducts) {
            $catalog = $catalog->concat(
                $products
                    ->map(fn ($p) => [
                        'kind'  => 'product',
                        'id'    => $p->id,
                        'name'  => $p->name,
                        'price' => (float) $p->price,
                        'stock' => (float) ($stock[$p->id] ?? 0),
                        'image' => $p->image_url,
                    ])
            );
        }

        if ($company->planAllows('loyalty')) {
            $catalog = $catalog->concat(
                MembershipPlan::with('sessions.service')->where('company_id', $companyId)->where('active', true)
                    ->orderBy('sort_order')->orderBy('name')->get()
                    ->map(fn ($m) => [
                        'kind'     => 'membership',
                        'id'       => $m->id,
                        'name'     => $m->name,
                        'price'    => (float) $m->price,
                        'duration' => $m->durationLabel(),
                        'detail'   => trim(((float) $m->discount_percent > 0 ? rtrim(rtrim(number_format((float) $m->discount_percent, 2), '0'), '.') . ' % en ' . mb_strtolower($m->scopeLabel()) : '')
                            . ($m->totalSessions() > 0 ? ' · ' . $m->sessions->map(fn ($s) => $s->quantity . '× ' . ($s->service?->name ?? '?'))->implode(', ') : ''), ' ·'),
                    ])
            );
        }

        return $catalog->concat($this->combos($companyId, $sellsProducts, $warehouseId))->concat($this->packages($companyId))->values();
    }

    /** Combos a la venta. Con productos, se vende hasta donde alcance el stock. */
    protected function combos(int $companyId, bool $sellsProducts, ?int $warehouseId = null)
    {
        $stock = app(\App\Services\StockService::class);

        return Combo::with(['items.service', 'items.product'])->where('company_id', $companyId)->where('active', true)
            ->orderBy('sort_order')->orderBy('name')->get()
            ->filter(fn ($c) => $c->items->isNotEmpty() && ($sellsProducts || !$c->hasProducts()))
            ->map(function ($c) use ($stock, $companyId, $warehouseId) {
                $products = $c->items->whereNotNull('product_id');
                $have = $stock->available($products->pluck('product_id')->all(), $companyId, $warehouseId);

                return [
                    'kind'   => 'combo',
                    'id'     => $c->id,
                    'name'   => $c->name,
                    'price'  => (float) $c->price,
                    'list'   => $c->listPrice(),
                    'detail' => $c->summary(),
                    'image'  => $c->image_url,
                    // Cuántos combos alcanza el stock (null = sin productos, sin límite).
                    'stock'  => $products->isEmpty() ? null
                        : (float) $products->map(fn ($i) => floor(($have[$i->product_id] ?? 0) / max(0.01, (float) $i->quantity)))->min(),
                ];
            })->values();
    }

    /** Paquetes de sesiones a la venta. */
    protected function packages(int $companyId)
    {
        return ServicePackage::with('items.service')->where('company_id', $companyId)->where('active', true)
            ->orderBy('sort_order')->orderBy('name')->get()
            ->filter(fn ($p) => $p->items->isNotEmpty())
            ->map(fn ($p) => [
                'kind'     => 'package',
                'id'       => $p->id,
                'name'     => $p->name,
                'price'    => (float) $p->price,
                'list'     => $p->listPrice(),
                'duration' => $p->validityLabel(),
                'detail'   => $p->summary(),
                'image'    => $p->image_url,
            ])->values();
    }

    /**
     * Carrito armado desde una cotización. Vigente: con sus precios.
     * Vencida: con los precios actuales del catálogo (y se avisa).
     */
    protected function fromQuote(int $quoteId, int $companyId, $catalog): ?array
    {
        $quote = Quote::with('items')->where('company_id', $companyId)->find($quoteId);
        if (!$quote || !$quote->canConvert()) {
            return ['error' => $quote ? 'La cotización ' . $quote->quote_number . ' ya está ' . mb_strtolower($quote->stateLabel()) . '.' : 'Cotización no encontrada.'];
        }

        $valid = $quote->isValid();
        $prices = collect($catalog)->mapWithKeys(fn ($it) => [$it['kind'] . ':' . $it['id'] => $it['price']]);
        $items = [];
        $missing = 0;

        foreach ($quote->items as $item) {
            $key = $item->catalogKey();
            if (!$key || !$prices->has($key)) {
                $missing++;
                continue;
            }
            [$kind, $id] = explode(':', $key);
            $items[] = [
                'service_id'         => $kind === 'service' ? $id : null,
                'product_id'         => $kind === 'product' ? $id : null,
                'combo_id'           => $kind === 'combo' ? $id : null,
                'service_package_id' => $kind === 'package' ? $id : null,
                'membership_plan_id' => $kind === 'membership' ? $id : null,
                'quantity'           => (float) $item->quantity,
                'unit_price'         => $valid ? (float) $item->unit_price : $prices[$key],
                'discount'           => $valid ? (float) $item->discount : 0,
                'personal_id'        => $item->personal_id,
            ];
        }

        return [
            'id'      => $quote->id,
            'number'  => $quote->quote_number,
            'valid'   => $valid,
            'message' => ($valid
                    ? 'Venta desde la cotización ' . $quote->quote_number . ': se respetan sus precios (vigente hasta el ' . $quote->valid_until->format('d/m/Y') . ').'
                    : 'La cotización ' . $quote->quote_number . ' venció el ' . $quote->valid_until->format('d/m/Y') . ': se cargaron los precios actuales.')
                . ($missing ? " {$missing} línea(s) ya no están en el catálogo y no se cargaron." : ''),
            'old'     => [
                'items'           => $items,
                'client_id'       => $quote->client_id,
                'client_name'     => $quote->client_name,
                'personal_id'     => $quote->personal_id,
                'global_discount' => $valid ? (float) $quote->global_discount : 0,
                'notes'           => $quote->notes,
            ],
        ];
    }

    /**
     * Cobro desde una cita: su cliente, profesional, sucursal y servicio (al precio
     * de la cita). Suma las otras citas del mismo cliente ese día que estén en
     * atención y sin cobrar, para cobrar todo junto. Lo usan la web y la app.
     */
    public static function fromAppointment(int $appointmentId, int $companyId, $catalog): array
    {
        $appointment = \App\Models\Appointment::with(['client', 'service', 'specialist', 'sale'])->where('company_id', $companyId)->find($appointmentId);
        if (!$appointment) {
            return ['error' => 'Cita no encontrada.'];
        }
        if ($appointment->sale_id) {
            return ['error' => 'Esta cita ya se cobró en la venta ' . ($appointment->sale?->sale_number ?? '') . '.', 'sale_id' => $appointment->sale_id];
        }
        if (!$appointment->canCharge()) {
            return ['error' => 'La cita está ' . mb_strtolower($appointment->statusLabel()) . ': no se puede cobrar.'];
        }

        // Las demás citas del cliente ese día, ya atendidas y sin cobrar.
        $group = collect([$appointment]);
        if ($appointment->client_id) {
            $group = $group->concat(\App\Models\Appointment::with(['service', 'specialist'])->where('company_id', $companyId)
                ->where('client_id', $appointment->client_id)->whereKeyNot($appointment->id)
                ->whereDate('starts_at', $appointment->starts_at->toDateString())
                ->where('status', 'en_atencion')->whereNull('sale_id')->orderBy('starts_at')->get());
        }

        $services = collect($catalog)->where('kind', 'service')->keyBy('id');
        $items = [];
        $missing = [];
        foreach ($group as $a) {
            if (!$a->service_id || !$services->has($a->service_id)) {
                $missing[] = $a->starts_at->format('H:i');
                continue;
            }
            $items[] = [
                'service_id'  => $a->service_id,
                'name'        => $services[$a->service_id]['name'],
                'quantity'    => 1,
                'unit_price'  => (float) $a->price,
                'discount'    => 0,
                'personal_id' => $a->personal_id,
            ];
        }

        $who = $appointment->client?->full_name ?? 'Cliente';
        $list = $group->map(fn ($a) => $a->starts_at->format('H:i') . ' ' . ($a->service?->name ?? 'Sin servicio')
            . ($a->specialist ? ' (' . $a->specialist->full_name . ')' : ''))->implode(' · ');

        return [
            'ids'     => $group->pluck('id')->values()->all(),
            'message' => ($group->count() > 1 ? "Cobro de {$group->count()} citas de {$who}: " : "Cobro de la cita de {$who}: ") . $list
                . '. Al cobrar, ' . ($group->count() > 1 ? 'quedan completadas' : 'queda completada') . ' y ligada' . ($group->count() > 1 ? 's' : '') . ' a la venta.'
                . ($missing ? ' La cita de las ' . implode(', ', $missing) . ' no tiene un servicio activo: agrégalo a mano.' : ''),
            'old'     => [
                'items'       => $items,
                'client_id'   => $appointment->client_id,
                'client_name' => $appointment->client?->full_name,
                'personal_id' => $appointment->personal_id,
                'branch_id'   => $appointment->branch_id,
            ],
        ];
    }

    /** Búsqueda de clientes por nombre, teléfono o documento (top 10). */
    public function clients(Request $request): JsonResponse
    {
        $term = trim((string) $request->input('q'));
        $companyId = auth()->user()->getCurrentCompany()?->id;

        $clients = Client::where('company_id', $companyId)
            ->where('active', true)
            ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w
                ->where('full_name', 'like', "%{$term}%")
                ->orWhere('phone', 'like', "%{$term}%")
                ->orWhere('id_number', 'like', "%{$term}%")))
            ->orderBy('full_name')
            ->limit(10)
            ->get(['id', 'full_name', 'phone', 'id_number']);

        return response()->json($clients->map(fn ($c) => [
            'id'       => $c->id,
            'name'     => $c->full_name,
            'phone'    => $c->phone,
            'document' => $c->id_number,
        ]));
    }

    /** Ficha corta del cliente: membresía vigente y puntos. */
    public function client(Client $client): JsonResponse
    {
        abort_if($client->company_id !== auth()->user()->getCurrentCompany()?->id, 403);

        return response()->json($this->checkout->clientSummary($client));
    }

    /** Alta rápida de cliente desde el POS. */
    public function storeClient(Request $request): JsonResponse
    {
        $user = auth()->user();
        $company = $user->getCurrentCompany();
        abort_unless($company && ($user->is_super_admin || $user->hasPermissionInCompany('clients.create', $company)), 403);

        $data = $request->validate([
            'full_name' => ['required', 'string', 'max:255'],
            'phone'     => ['nullable', 'string', 'max:30'],
            'id_number' => ['nullable', 'string', 'max:50'],
        ], ['full_name.required' => 'Escribe el nombre del cliente.']);

        $client = Client::create($data + [
            'company_id' => $company->id,
            'active'     => true,
            'source'     => 'Punto de venta',
            'created_by' => $user->id,
        ]);

        return response()->json($this->checkout->clientSummary($client), 201);
    }

    /**
     * Existencias del catálogo en el almacén de una sucursal: el POS las pide
     * cuando se elige una caja de otra sucursal, para no ofrecer lo que allí no hay.
     */
    public function stock(Request $request): JsonResponse
    {
        $company = auth()->user()->getCurrentCompany();
        abort_unless($company, 403);
        $resolver = app(\App\Services\BranchResolver::class);
        $branchId = $resolver->resolve($company->id, $request->integer('branch') ?: null, userId: auth()->id());
        $catalog = $this->catalog($company, app(\App\Services\StockService::class)->warehouseFor($company->id, $branchId));

        return response()->json([
            'branch_id' => $branchId,
            'items'     => $catalog->filter(fn ($it) => in_array($it['kind'], ['product', 'combo'], true))
                ->map(fn ($it) => ['key' => $it['kind'] . ':' . $it['id'], 'stock' => $it['stock'] ?? null])->values(),
        ]);
    }

    /** Desglose autoritativo del carrito (el mismo cálculo que el cobro). */
    public function quote(Request $request): JsonResponse
    {
        $company = auth()->user()->getCurrentCompany();
        abort_unless($company, 403);

        $data = $request->validate(CheckoutService::rules($company->id, forStore: false));
        $data['items'] = $data['items'] ?? [];

        return response()->json($this->checkout->quote($data, $company));
    }

    /** Métodos de pago activos con su icono y si suman al efectivo de caja. */
    public function paymentMethods(int $companyId): array
    {
        $setting = CompanySetting::current($companyId);
        $accepted = $setting->acceptedCurrencies();
        $methods = PaymentMethod::where('company_id', $companyId)->where('active', true)
            ->orderBy('sort_order')->orderBy('name')
            ->get(['code', 'name', 'icon', 'affects_cash', 'is_default', 'currency'])
            // Las de una moneda que el salón ya no acepta no se ofrecen.
            ->filter(fn ($m) => !$m->currency || isset($accepted[$m->currency]))
            ->map(fn ($m) => [
                'code'     => $m->code,
                'name'     => $m->name,
                'icon'     => $m->icon ?: 'bi-credit-card-2-front',
                'cash'     => (bool) $m->affects_cash,
                'default'  => (bool) $m->is_default,
                'currency' => $m->currency,
                'symbol'   => $m->currency ? $setting->symbolFor($m->currency) : $setting->currency_symbol,
            ])->values()->all();

        if ($methods) {
            return $methods;
        }

        // Sin catálogo propio: el base de PaymentMethod::FALLBACK.
        return collect(PaymentMethod::FALLBACK)->map(fn ($m, $code) => [
            'code'     => $code,
            'name'     => $m[0],
            'icon'     => $m[1],
            'cash'     => $m[2],
            'default'  => $code === 'efectivo',
            'currency' => null,
            'symbol'   => CompanySetting::current($companyId)->currency_symbol,
        ])->values()->all();
    }
}
