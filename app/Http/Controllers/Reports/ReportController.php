<?php

namespace App\Http\Controllers\Reports;

use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\CashMovement;
use App\Models\CashSession;
use App\Models\Client;
use App\Models\InventoryMovement;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\Sale;
use App\Models\SaleItem;
use Illuminate\Http\Request;
use App\Services\AnalysisReport;
use App\Services\FinanceReport;
use Illuminate\Support\Facades\DB;
use App\Services\InventoryReport;
use Illuminate\Support\Carbon;

/**
 * Modulo de Reportes: una sola pantalla con los tipos como pestanas.
 * Es administrativo (no depende del plan), pero cada pestana solo se ofrece
 * si la empresa tiene el modulo de origen y el usuario el permiso.
 */
class ReportController extends Controller
{
    public function index(Request $request)
    {
        $user = auth()->user();
        $company = $user->getCurrentCompany();

        if (!$company) {
            return view('reports.index', ['noCompany' => true, 'available' => [], 'type' => null]);
        }

        $available = $this->availableFor($user, $company);
        // En la web, «Análisis» ya está dentro de Ventas, Servicios y Personal (gráficos
        // comparativos); en la app es su pantalla de gráficos. Enlaces viejos: Análisis → Ventas,
        // Caja → Finanzas si la ve (tiene lo mismo: resultados, movimientos, cuentas y cierres).
        unset($available['analisis']);

        $type = $request->input('type');
        $type = ['analisis' => 'ventas', 'caja' => isset($available['finanzas']) ? 'finanzas' : 'caja'][$type] ?? $type;
        if (!$type || !isset($available[$type])) {
            $type = array_key_first($available);
        }

        $from = Carbon::parse($request->input('from', today()->startOfMonth()->toDateString()))->startOfDay();
        $to   = Carbon::parse($request->input('to', today()->toDateString()))->endOfDay();

        // Sucursal: solo en los reportes que la guardan y si el salón tiene más de una.
        $branches = \App\Support\BranchFilter::options($company->id);
        $branchId = \App\Support\BranchFilter::current($request, $company->id);
        // Finanzas solo se separa por sucursal en «Cierres» (las cajas son de una sucursal).
        $byBranch = $branches && (in_array($type, \App\Support\BranchFilter::REPORTS, true)
            || ($type === 'finanzas' && $request->input('tab') === 'cierres'));

        $data = [
            'noCompany' => false,
            'available' => $available,
            'type' => $type,
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'branches' => $branches,
            'branchId' => $branchId,
            'byBranch' => $byBranch,
        ];
        $reportBranch = $byBranch ? $branchId : null;

        // Ganancias tiene su propia vista, la misma estructura que la app.
        if ($type === 'ganancias') {
            $scope = in_array($request->input('scope'), \App\Services\ProfitReport::SCOPES, true) ? $request->input('scope') : 'ambos';
            $data['profit'] = (new \App\Services\ProfitReport($company->id, $from, $to, $scope, $reportBranch))->build();
            $data['setting'] = \App\Models\CompanySetting::current($company->id);
        } elseif ($type === 'inventario') {
            $report = new InventoryReport($company->id);
            // Venir con una sucursal elegida abre el inventario de su almacén.
            $warehouseParam = $request->has('warehouse') ? $request->integer('warehouse')
                : ($branchId ? \App\Models\Branch::withoutGlobalScopes()->whereKey($branchId)->value('warehouse_id') : null);
            $warehouse = \App\Models\Warehouse::withoutGlobalScopes()->where('company_id', $company->id)->whereKey($warehouseParam)->value('id');
            $data['inventory'] = $report->build($warehouse);
            $data['inventoryMovements'] = $report->movements($from, $to);
            $data['setting'] = \App\Models\CompanySetting::current($company->id);
        } elseif ($type === 'finanzas') {
            $tab = in_array($request->input('tab'), FinanceReport::TABS, true) ? $request->input('tab') : 'resultados';
            $scope = in_array($request->input('scope'), FinanceReport::SCOPES, true) ? $request->input('scope') : 'caja';
            $dir = in_array($request->input('dir'), FinanceReport::DIRECTIONS, true) ? $request->input('dir') : 'todos';
            $data['finance'] = (new FinanceReport($company->id, $from, $to, $tab === 'cierres' ? $reportBranch : null))->build($tab, $scope, $dir);
            $data['financeFirstDate'] = FinanceReport::firstDate($company->id)->toDateString();
            $data['company_id'] = $company->id;
            $data['setting'] = \App\Models\CompanySetting::current($company->id);
        } elseif ($type) {
            $data['report'] = $this->build($type, $from, $to, $company->id, $reportBranch);
        }

        // Ventas, servicios y personal: los mismos gráficos comparativos de la app
        // (Análisis). Comparan semana y mes hasta hoy; no dependen del filtro de fechas.
        if (in_array($type, ['ventas', 'servicios', 'personal'], true)) {
            $analysis = new AnalysisReport($company->id, $reportBranch);
            $data['analysis'] = $type === 'personal'
                ? $analysis->personal($this->canSeeCommissions($user, $company))
                : $analysis->series($type);
            $data['currency'] = \App\Models\CompanySetting::current($company->id)->currency_symbol;
        }

        return view('reports.index', $data);
    }

    /** Reportes con indicadores y tablas que se pueden bajar a Excel. */
    public const EXPORTABLE = ['ventas', 'servicios', 'clientes', 'compras', 'personal', 'caja'];

    /** Baja a Excel el reporte tal como se ve: una hoja «Resumen» y una por tabla. */
    public function export(Request $request)
    {
        $user = auth()->user();
        $company = $user->getCurrentCompany();
        abort_unless($company, 404);

        $type = (string) $request->input('type');
        $branchId = \App\Support\BranchFilter::options($company->id) && in_array($type, \App\Support\BranchFilter::REPORTS, true)
            ? \App\Support\BranchFilter::current($request, $company->id) : null;

        return $this->exportFile($user, $company, $type, $request->input('from'), $request->input('to'), $branchId);
    }

    /**
     * Excel pedido desde la app: el navegador del teléfono abre un enlace firmado
     * (vence en minutos) que lleva el usuario, la empresa y el reporte. Se vuelven
     * a revisar el acceso a la empresa y los permisos al bajarlo.
     */
    public function exportSigned(Request $request, \App\Models\User $user)
    {
        $company = $user->is_super_admin
            ? \App\Models\Company::find($request->integer('company'))
            : $user->activeCompanies()->whereKey($request->integer('company'))->first();
        abort_unless($company && $user->active !== false, 403);

        // Mismo contexto que una petición de la app: usuario, empresa y zona horaria.
        auth()->setUser($user);
        app()->instance('api.company', $company);
        app(\App\Support\Tenancy::class)->set($company->id);
        abort_unless($user->is_super_admin || $user->hasPermissionInCompany('reports.view', $company), 403);

        $type = (string) $request->input('type');
        $branchId = in_array($type, \App\Support\BranchFilter::REPORTS, true)
            ? \App\Support\BranchFilter::resolve($company->id, $request->input('branch'))
            : null;

        return $this->exportFile($user, $company, $type, $request->input('from'), $request->input('to'), $branchId);
    }

    /** Enlace firmado para bajar el Excel desde la app (lo pide la API). */
    public function signedExportUrl(\App\Models\User $user, \App\Models\Company $company, string $type, string $from, string $to, ?int $branchId): string
    {
        return \Illuminate\Support\Facades\URL::temporarySignedRoute('reports.export.signed', now()->addMinutes(10), array_filter([
            'user' => $user->id, 'company' => $company->id, 'type' => $type, 'from' => $from, 'to' => $to, 'branch' => $branchId,
        ], fn ($v) => $v !== null));
    }

    protected function exportFile(\App\Models\User $user, \App\Models\Company $company, string $type, ?string $from, ?string $to, ?int $branchId)
    {
        abort_unless(in_array($type, self::EXPORTABLE, true) && isset($this->availableFor($user, $company)[$type]), 403);

        $from = Carbon::parse($from ?: today()->startOfMonth()->toDateString())->startOfDay();
        $to   = Carbon::parse($to ?: today()->toDateString())->endOfDay();

        $report = $this->build($type, $from, $to, $company->id, $branchId);
        $label = $this->availableFor($user, $company)[$type];
        $currency = \App\Models\CompanySetting::current($company->id)->currency_symbol;
        $intro = [
            'Reporte de ' . mb_strtolower($label) . ' · ' . $company->name,
            'Del ' . $from->format('d/m/Y') . ' al ' . $to->format('d/m/Y')
                . (!empty($report['branch']) ? ' · Sucursal: ' . $report['branch'] : ' · Todo el salón')
                . ($currency ? ' · Montos en ' . $currency : ''),
        ];

        $xlsx = new \App\Support\XlsxWriter();
        $xlsx->sheet('Resumen', array_map(fn ($k) => [$k['label'], $k['value']], $report['kpis'] ?? []), ['Indicador', 'Valor'],
            array_merge($intro, !empty($report['note']) ? [$report['note']] : []));
        foreach ($report['tables'] ?? [] as $table) {
            // El nombre de la hoja es corto; el título completo va arriba.
            $xlsx->sheet(trim(preg_replace('/[:(].*$/u', '', $table['title'])), $table['rows'], $table['head'], [$table['title'], $intro[1]]);
        }

        $path = tempnam(sys_get_temp_dir(), 'xlsx');
        $xlsx->save($path);
        $name = 'reporte-' . $type . '-' . $from->toDateString() . '_' . $to->toDateString() . '.xlsx';

        return response()->download($path, $name, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'])->deleteFileAfterSend();
    }

    /** Reportes que puede ver el usuario: módulo en el plan + permiso. Lo usa también la app. */
    public function availableFor(\App\Models\User $user, \App\Models\Company $company): array
    {
        $can = fn (string $feature, string $perm) => $company->planAllows($feature)
            && ($user->is_super_admin || $user->hasPermissionInCompany($perm, $company));

        // Con la sucursal fija no se ofrecen los reportes que son de todo el salón.
        $locked = \App\Support\BranchFilter::locked($company->id) !== null;

        $finance = !$locked && $can('finance', 'cash.view') && $can('finance', 'accounts.view');

        return array_filter([
            'ventas'     => $can('sales', 'sales.view') ? 'Ventas' : null,
            'servicios'  => $can('catalog', 'services.view') ? 'Servicios' : null,
            'clientes'   => $can('crm', 'clients.view') ? 'Clientes' : null,
            'inventario' => $can('inventory', 'stock.view') ? 'Inventario' : null,
            'compras'    => !$locked && $can('purchasing', 'purchases.view') ? 'Compras' : null,
            'personal'   => $can('sales', 'sales.view') && ($user->is_super_admin || $user->hasPermissionInCompany('personal.view', $company)) ? 'Personal' : null,
            // «Caja» repite lo de Finanzas: solo se ofrece a quien no ve Finanzas (p. ej. un cajero).
            'caja'       => !$finance && $can('finance', 'cash.view') ? 'Caja' : null,
            // «Análisis» solo lo usa la app (gráficos); en la web va dentro de Ventas.
            'analisis'   => $can('sales', 'sales.view') ? 'Análisis' : null,
            'ganancias'  => $can('sales', 'sales.view') && $can('finance', 'cash.view') ? 'Ganancias' : null,
            'finanzas'   => $finance ? 'Finanzas' : null,
        ]);
    }

    /** Sucursal elegida en el reporte que se arma (null = todo el salón). */
    protected ?int $branchId = null;

    /** Indicadores y tablas de un reporte (misma estructura en la web y la app). */
    public function build(string $type, Carbon $from, Carbon $to, int $companyId, ?int $branchId = null): array
    {
        $this->branchId = in_array($type, \App\Support\BranchFilter::REPORTS, true) ? $branchId : null;

        $report = match ($type) {
            'ventas'     => $this->ventas($from, $to),
            'servicios'  => $this->servicios($from, $to),
            'clientes'   => $this->clientes($from, $to, $companyId),
            'inventario' => $this->inventario($from, $to),
            'compras'    => $this->compras($from, $to),
            'personal'   => $this->personal($from, $to, $companyId),
            'caja'       => $this->caja($from, $to, $companyId),
            'ganancias'  => $this->profitTables($from, $to, $companyId),
            'finanzas'   => $this->financeTables($from, $to, $companyId),
            default      => [],
        };

        if ($this->branchId && $report) {
            $name = \App\Models\Branch::withoutGlobalScopes()->whereKey($this->branchId)->value('name');
            $report['branch'] = $name;
            $note = $this->branchNote($type);
            if ($note) {
                $report['note'] = trim(($report['note'] ?? '') . ' ' . $note);
            }
        }

        return $report;
    }

    /** Lo que sigue siendo de todo el salón aunque se elija una sucursal. */
    protected function branchNote(string $type): ?string
    {
        return match ($type) {
            'clientes' => 'Los clientes son de todo el salón: «Registrados» no se separa por sucursal y un cliente es recurrente si ya compró antes en cualquier sucursal.',
            'caja'     => 'Las cuentas (banco, billeteras) son de todo el salón y no se muestran por sucursal.',
            'ganancias' => 'Los gastos operativos cuentan los registrados en una caja o con la sucursal anotada.',
            default    => null,
        };
    }

    /** Aplica la sucursal elegida a una consulta (columna branch_id de la tabla). */
    protected function onBranch($query, string $column = 'branch_id')
    {
        return $this->branchId ? $query->where($column, $this->branchId) : $query;
    }

    /** Devoluciones de ventas de la sucursal elegida. */
    protected function returns()
    {
        return \App\Models\SaleReturn::query()->when($this->branchId, fn ($q) => $q->whereHas('sale', fn ($s) => $s->withoutGlobalScopes()->where('branch_id', $this->branchId)));
    }

    /** Ganancias en indicadores y tablas, para las versiones de la app que aún piden este formato. */
    protected function financeTables(Carbon $from, Carbon $to, int $companyId): array
    {
        $r = (new FinanceReport($companyId, $from, $to))->build();
        $money = fn ($n) => number_format((float) $n, 2);
        $rows = fn (array $side) => array_map(fn ($row) => [$row['label'], $money($row['amount'])], $side['rows']);

        return [
            'kpis' => [
                ['label' => 'Ingresos', 'value' => $money($r['income']['total']), 'icon' => 'bi-arrow-up-circle', 'color' => '#14b8a6'],
                ['label' => 'Egresos', 'value' => $money($r['expense']['total']), 'icon' => 'bi-arrow-down-circle', 'color' => '#ef4444'],
                ['label' => 'Utilidad', 'value' => $money($r['profit']), 'icon' => 'bi-piggy-bank', 'color' => '#6366f1'],
            ],
            'tables' => [
                ['title' => 'Ingresos', 'head' => ['Categoría', 'Monto'], 'rows' => $rows($r['income'])],
                ['title' => 'Egresos', 'head' => ['Categoría', 'Monto'], 'rows' => $rows($r['expense'])],
            ],
            'note' => $r['note'],
        ];
    }

    protected function profitTables(Carbon $from, Carbon $to, int $companyId): array
    {
        $p = (new \App\Services\ProfitReport($companyId, $from, $to, 'ambos', $this->branchId))->build();
        $money = fn ($n) => number_format((float) $n, 2);

        return [
            'kpis' => [
                ['label' => 'Ingresos', 'value' => $money($p['summary']['revenue']), 'icon' => 'bi-cash-coin', 'color' => '#14b8a6'],
                ['label' => 'Ganancia', 'value' => $money($p['summary']['profit']), 'icon' => 'bi-bar-chart', 'color' => '#6366f1'],
                ['label' => 'Ganancia neta', 'value' => $money($p['net']['profit']), 'icon' => 'bi-piggy-bank', 'color' => $p['net']['profit'] >= 0 ? '#10b981' : '#ef4444'],
                ['label' => 'Margen', 'value' => number_format($p['summary']['margin'], 1) . ' %', 'icon' => 'bi-percent', 'color' => '#0ea5e9'],
            ],
            'tables' => [[
                'title' => 'Estado de resultados',
                'head' => ['Concepto', 'Monto'],
                'rows' => [
                    ['Ingresos', $money($p['summary']['revenue'])],
                    ['(−) Costo y comisiones', $money(-$p['summary']['cost'])],
                    ['Ganancia', $money($p['summary']['profit'])],
                    ['(−) Gastos operativos', $money(-$p['net']['expenses'])],
                    ['Ganancia neta', $money($p['net']['profit'])],
                ],
            ]],
            'note' => $p['note'],
        ];
    }

    protected function ventas(Carbon $from, Carbon $to): array
    {
        $base = fn () => $this->onBranch(Sale::where('status', 'completada')->whereBetween('sale_date', [$from, $to]));

        $total = (float) $base()->sum('total');
        $count = $base()->count();
        // Las devoluciones restan en la fecha en que se hicieron (no en la de la venta).
        $returned = (float) $this->returns()->whereBetween('return_date', [$from, $to])->sum('total');

        // El período anterior de igual duración, para comparar.
        $days = $from->diffInDays($to->copy()->startOfDay()) + 1;
        $prevFrom = $from->copy()->subDays($days);
        $prevTo = $from->copy()->subSecond();
        $prevSales = $this->onBranch(Sale::where('status', 'completada')->whereBetween('sale_date', [$prevFrom, $prevTo]));
        $prevCount = (clone $prevSales)->count();
        $prevNet = (float) (clone $prevSales)->sum('total') - (float) $this->returns()->whereBetween('return_date', [$prevFrom, $prevTo])->sum('total');
        $prevTicket = $prevCount ? (float) $prevSales->sum('total') / $prevCount : 0.0;
        $ticket = $count ? $total / $count : 0.0;
        $delta = fn (float $a, float $b) => $b == 0.0 ? ($a > 0 ? 'nuevo' : '—') : (($a >= $b ? '+' : '') . number_format(($a - $b) * 100 / $b, 1) . ' %');
        $weekdays = [1 => 'Domingo', 'Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado'];

        return [
            'kpis' => [
                ['label' => 'Total vendido', 'value' => number_format($total, 2), 'icon' => 'bi-cash-coin', 'color' => '#14b8a6'],
                ['label' => 'Devoluciones', 'value' => number_format($returned, 2), 'icon' => 'bi-arrow-return-left', 'color' => '#f59e0b'],
                ['label' => 'Neto', 'value' => number_format($total - $returned, 2), 'icon' => 'bi-cash-stack', 'color' => '#0ea5e9'],
                ['label' => 'N. de ventas', 'value' => $count, 'icon' => 'bi-receipt', 'color' => '#6366f1'],
                ['label' => 'Ticket promedio', 'value' => number_format($ticket, 2), 'icon' => 'bi-graph-up', 'color' => '#10b981'],
            ],
            'tables' => [
                [
                    'title' => 'Comparación con el período anterior (' . $prevFrom->format('d/m') . '–' . $prevTo->format('d/m') . ')',
                    'head' => ['Indicador', 'Ahora', 'Antes', 'Variación'],
                    'rows' => [
                        ['Ventas netas', number_format($total - $returned, 2), number_format($prevNet, 2), $delta($total - $returned, $prevNet)],
                        ['N. de ventas', $count, $prevCount, $delta($count, $prevCount)],
                        ['Ticket promedio', number_format($ticket, 2), number_format($prevTicket, 2), $delta($ticket, $prevTicket)],
                    ],
                ],
                [
                    'title' => 'Por metodo de pago',
                    'head' => ['Metodo', 'Ventas', 'Total'],
                    'rows' => $base()->selectRaw('payment_method, COUNT(*) as n, SUM(total) as monto')
                        ->groupBy('payment_method')->orderByDesc('monto')->get()
                        ->map(fn ($r) => [ucfirst($r->payment_method), $r->n, number_format($r->monto, 2)])->all(),
                ],
                ...(!$this->branchId && \App\Models\Branch::count() > 1 ? [[
                    'title' => 'Por sucursal',
                    'head' => ['Sucursal', 'Ventas', 'Total'],
                    'rows' => $base()->selectRaw('branch_id, COUNT(*) as n, SUM(total) as monto')
                        ->groupBy('branch_id')->orderByDesc('monto')->with('branch')->get()
                        ->map(fn ($r) => [$r->branch?->name ?? 'Sin sucursal', $r->n, number_format($r->monto, 2)])->all(),
                ]] : []),
                // Multimoneda: lo cobrado en cada moneda (solo si se cobró en otra).
                ...(\App\Services\CollectedByCurrency::isMixed($cur = app(\App\Services\CollectedByCurrency::class)->rows((int) app(\App\Support\Tenancy::class)->id(), $from, $to, $this->branchId)) ? [[
                    'title' => 'Cobrado por moneda',
                    'head' => ['Moneda', 'Cobros', 'Monto', 'Equivale'],
                    'rows' => collect($cur)->map(fn ($c) => [$c['currency'] ?? 'Base', $c['count'], $c['symbol'] . ' ' . number_format($c['amount'], 2), number_format($c['base'], 2)])->all(),
                ]] : []),
                [
                    'title' => 'Por día de la semana',
                    'head' => ['Día', 'Ventas', 'Total'],
                    'rows' => $base()->selectRaw('DAYOFWEEK(sale_date) as d, COUNT(*) as n, SUM(total) as monto')
                        ->groupBy('d')->orderByDesc('monto')->get()
                        ->map(fn ($r) => [$weekdays[(int) $r->d] ?? $r->d, $r->n, number_format($r->monto, 2)])->all(),
                ],
                [
                    'title' => 'Por dia',
                    'head' => ['Dia', 'Ventas', 'Total'],
                    'rows' => $base()->selectRaw('DATE(sale_date) as dia, COUNT(*) as n, SUM(total) as monto')
                        ->groupBy('dia')->orderBy('dia')->get()
                        ->map(fn ($r) => [Carbon::parse($r->dia)->format('d/m/Y'), $r->n, number_format($r->monto, 2)])->all(),
                ],
            ],
        ];
    }

    /** Comisiones solo con el módulo en el plan y permiso de verlas. */
    protected function canSeeCommissions(\App\Models\User $user, \App\Models\Company $company): bool
    {
        return $company->planAllows('commissions')
            && ($user->is_super_admin || $user->hasPermissionInCompany('commissions.view', $company));
    }

    /**
     * Personal en el período: lo vendido (neto de devoluciones), sus servicios,
     * sus citas y, con permiso, sus comisiones.
     */
    protected function personal(Carbon $from, Carbon $to, int $companyId): array
    {
        $money = fn ($n) => number_format((float) $n, 2);
        $qty = fn ($n) => rtrim(rtrim(number_format((float) $n, 2), '0'), '.');

        $sales = DB::table('sale_details as d')->join('sales as s', 's.id', '=', 'd.sale_id')
            ->where('s.company_id', $companyId)->where('s.status', 'completada')
            ->whereNull('s.deleted_at')->whereNull('d.deleted_at')->whereNotNull('d.personal_id')
            ->whereBetween('s.sale_date', [$from, $to])
            ->when($this->branchId, fn ($q) => $q->where('s.branch_id', $this->branchId))
            ->groupBy('d.personal_id')
            ->selectRaw('d.personal_id as pid')
            ->selectRaw('SUM(CASE WHEN d.quantity > 0 THEN d.total * (d.quantity - d.returned_quantity) / d.quantity ELSE 0 END) as amount')
            ->selectRaw('SUM(CASE WHEN d.service_id IS NOT NULL THEN d.quantity - d.returned_quantity ELSE 0 END) as services')
            ->selectRaw('COUNT(DISTINCT s.id) as tickets')
            ->get()->keyBy('pid');

        $appts = DB::table('appointments')->where('company_id', $companyId)->whereNull('deleted_at')
            ->whereNotNull('personal_id')->whereBetween('starts_at', [$from, $to])
            ->when($this->branchId, fn ($q) => $q->where('branch_id', $this->branchId))
            ->groupBy('personal_id')
            ->selectRaw("personal_id, COUNT(*) as n, SUM(status = 'completada') as done, SUM(status IN ('cancelada', 'no_show')) as lost")
            ->get()->keyBy('personal_id');

        $user = auth()->user();
        $company = \App\Models\Company::find($companyId);
        $withCommissions = $user && $company && $this->canSeeCommissions($user, $company);
        $commissions = $withCommissions
            ? DB::table('commissions as m')->where('m.company_id', $companyId)->whereBetween('m.accrued_at', [$from, $to])
                ->when($this->branchId, fn ($q) => $q->whereIn('m.sale_id', DB::table('sales')->where('branch_id', $this->branchId)->select('id')))
                ->groupBy('m.personal_id')->selectRaw('m.personal_id, SUM(m.amount) as total')->pluck('total', 'personal_id')
            : collect();

        $ids = $sales->keys()->merge($appts->keys())->unique();
        $names = DB::table('personals')->where('company_id', $companyId)->whereIn('id', $ids)->pluck('full_name', 'id');

        $rows = $ids->map(fn ($id) => [
            'name'       => $names[$id] ?? 'N/D',
            'amount'     => (float) ($sales[$id]->amount ?? 0),
            'services'   => (float) ($sales[$id]->services ?? 0),
            'tickets'    => (int) ($sales[$id]->tickets ?? 0),
            'appts'      => (int) ($appts[$id]->n ?? 0),
            'done'       => (int) ($appts[$id]->done ?? 0),
            'lost'       => (int) ($appts[$id]->lost ?? 0),
            'commission' => (float) ($commissions[$id] ?? 0),
        ])->sortByDesc('amount')->values();

        $totalAppts = $rows->sum('appts');
        $lostRate = $totalAppts ? $rows->sum('lost') * 100 / $totalAppts : 0;

        return [
            'kpis' => array_values(array_filter([
                ['label' => 'Vendido por el personal', 'value' => $money($rows->sum('amount')), 'icon' => 'bi-cash-coin', 'color' => '#14b8a6'],
                ['label' => 'Servicios realizados', 'value' => $qty($rows->sum('services')), 'icon' => 'bi-scissors', 'color' => '#a855f7'],
                ['label' => 'Citas atendidas', 'value' => $rows->sum('done') . ' de ' . $totalAppts, 'icon' => 'bi-calendar-check', 'color' => '#6366f1'],
                ['label' => 'Citas perdidas', 'value' => number_format($lostRate, 1) . ' %', 'icon' => 'bi-calendar-x', 'color' => $lostRate > 15 ? '#ef4444' : '#f59e0b'],
                $withCommissions ? ['label' => 'Comisiones', 'value' => $money($rows->sum('commission')), 'icon' => 'bi-percent', 'color' => '#ec4899'] : null,
            ])),
            'tables' => [
                [
                    'title' => 'Ventas por profesional',
                    'head' => ['Profesional', 'Servicios', 'Ventas', 'Total'],
                    'rows' => $rows->filter(fn ($r) => $r['amount'] != 0 || $r['services'] != 0)
                        ->map(fn ($r) => [$r['name'], $qty($r['services']), $r['tickets'], $money($r['amount'])])->values()->all(),
                ],
                [
                    'title' => 'Citas por profesional',
                    'head' => ['Profesional', 'Citas', 'Atendidas', 'Perdidas'],
                    'rows' => $rows->filter(fn ($r) => $r['appts'] > 0)->sortByDesc('appts')
                        ->map(fn ($r) => [$r['name'], $r['appts'], $r['done'], $r['lost']])->values()->all(),
                ],
                ...($withCommissions ? [[
                    'title' => 'Comisiones generadas',
                    'head' => ['Profesional', 'Vendido', 'Comisión'],
                    'rows' => $rows->filter(fn ($r) => $r['commission'] != 0)->sortByDesc('commission')
                        ->map(fn ($r) => [$r['name'], $money($r['amount']), $money($r['commission'])])->values()->all(),
                ]] : []),
            ],
        ];
    }

    protected function servicios(Carbon $from, Carbon $to): array
    {
        // Neto de devoluciones: se descuenta la parte devuelta de cada línea.
        $vendidos = SaleItem::selectRaw('service_id, SUM(quantity - returned_quantity) as cantidad,'
                . ' SUM(CASE WHEN quantity > 0 THEN total * (quantity - returned_quantity) / quantity ELSE 0 END) as monto')
            ->whereNotNull('service_id')
            ->whereHas('sale', fn ($q) => $this->onBranch($q->where('status', 'completada')->whereBetween('sale_date', [$from, $to])))
            ->groupBy('service_id')->orderByDesc('monto')->with('service')->limit(15)->get();

        $citas = Appointment::selectRaw('service_id, COUNT(*) as n')
            ->whereNotNull('service_id')
            ->whereBetween('starts_at', [$from, $to])
            ->when($this->branchId, fn ($q) => $q->where('branch_id', $this->branchId))
            ->groupBy('service_id')->orderByDesc('n')->with('service')->limit(15)->get();

        return [
            'kpis' => [
                ['label' => 'Servicios vendidos', 'value' => (int) $vendidos->sum('cantidad'), 'icon' => 'bi-scissors', 'color' => '#a855f7'],
                ['label' => 'Ingresos por servicios', 'value' => number_format((float) $vendidos->sum('monto'), 2), 'icon' => 'bi-cash', 'color' => '#14b8a6'],
                ['label' => 'Citas en el periodo', 'value' => (int) $citas->sum('n'), 'icon' => 'bi-calendar-check', 'color' => '#6366f1'],
            ],
            'tables' => [
                [
                    'title' => 'Servicios mas vendidos',
                    'head' => ['Servicio', 'Cantidad', 'Total'],
                    'rows' => $vendidos->map(fn ($r) => [$r->service?->name ?? 'N/D', rtrim(rtrim(number_format($r->cantidad, 2), '0'), '.'), number_format($r->monto, 2)])->all(),
                ],
                [
                    'title' => 'Servicios mas agendados',
                    'head' => ['Servicio', 'Citas'],
                    'rows' => $citas->map(fn ($r) => [$r->service?->name ?? 'N/D', $r->n])->all(),
                ],
            ],
        ];
    }

    /** Días sin venir para considerar a un cliente frecuente «en riesgo». */
    public const CLIENT_RISK_DAYS = 60;

    /** Nombre del salón para los mensajes (el comercial, si lo tiene). */
    protected ?string $salonName = null;

    /** Cliente en riesgo: teléfono y mensaje «te extrañamos» listo para WhatsApp (web y app). */
    protected function winBackContact(int $id, string $name, ?string $phone, int $companyId): array
    {
        $this->salonName ??= \App\Models\CompanySetting::current($companyId)->invoice_business_name
            ?: (string) \App\Models\Company::whereKey($companyId)->value('name');
        $first = mb_convert_case(mb_strtolower(explode(' ', trim($name))[0] ?? ''), MB_CASE_TITLE);
        $message = "Hola {$first}, hace tiempo no te vemos en {$this->salonName} y te extrañamos. ¿Te reservamos un turno esta semana?";

        return [
            'client_id' => $id,
            'name'      => $name,
            'phone'     => $phone ?: null,
            'message'   => $message,
            'whatsapp'  => $phone ? app(\App\Services\MessageService::class)->whatsappLink($phone, $message) : null,
        ];
    }

    /** El período anterior de igual duración: [desde, hasta]. */
    protected function previousPeriod(Carbon $from, Carbon $to): array
    {
        $days = $from->diffInDays($to->copy()->startOfDay()) + 1;

        return [$from->copy()->subDays($days), $from->copy()->subSecond()];
    }

    /** Variación porcentual para las tablas de comparación. */
    protected function delta(float $now, float $before): string
    {
        if ($before == 0.0) {
            return $now > 0 ? 'nuevo' : '—';
        }

        return ($now >= $before ? '+' : '') . number_format(($now - $before) * 100 / $before, 1) . ' %';
    }

    /** Ventas completadas con cliente (neto de devoluciones), de la sucursal elegida. */
    protected function clientSales(int $companyId)
    {
        return DB::table('sales as s')->join('clients as c', 'c.id', '=', 's.client_id')
            ->where('s.company_id', $companyId)->where('s.status', 'completada')
            ->whereNull('s.deleted_at')->whereNull('c.deleted_at')
            ->when($this->branchId, fn ($q) => $q->where('s.branch_id', $this->branchId));
    }

    /** Clientes atendidos en un período: nuevos (primera compra) y recurrentes. */
    protected function clientStats(Carbon $from, Carbon $to, int $companyId): array
    {
        // Recurrente: ya había comprado antes del período (en cualquier sucursal).
        $rows = $this->clientSales($companyId)->whereBetween('s.sale_date', [$from, $to])
            ->groupBy('s.client_id')
            ->selectRaw('s.client_id, COUNT(*) as visits, SUM(s.total - s.returned_total) as net, EXISTS(
                SELECT 1 FROM sales p WHERE p.client_id = s.client_id AND p.company_id = ? AND p.status = ?
                AND p.deleted_at IS NULL AND p.sale_date < ?) as came_before', [$companyId, 'completada', $from])
            ->get();

        $attended = $rows->count();
        $recurring = $rows->where('came_before', 1)->count();

        return [
            'attended'   => $attended,
            'new'        => $attended - $recurring,
            'recurring'  => $recurring,
            'net'        => (float) $rows->sum('net'),
            'avg_spend'  => $attended ? (float) $rows->sum('net') / $attended : 0.0,
            'avg_visits' => $attended ? $rows->sum('visits') / $attended : 0.0,
            'registered' => Client::withoutGlobalScopes()->where('company_id', $companyId)->whereBetween('created_at', [$from, $to])->count(),
        ];
    }

    protected function clientes(Carbon $from, Carbon $to, int $companyId): array
    {
        $now = $this->clientStats($from, $to, $companyId);
        [$prevFrom, $prevTo] = $this->previousPeriod($from, $to);
        $prev = $this->clientStats($prevFrom, $prevTo, $companyId);
        $money = fn ($n) => number_format((float) $n, 2);
        $date = fn ($d) => Carbon::parse($d)->format('d/m/Y');

        $top = $this->clientSales($companyId)->whereBetween('s.sale_date', [$from, $to])
            ->groupBy('c.id', 'c.full_name')
            ->selectRaw('c.full_name as name, COUNT(*) as visits, SUM(s.total - s.returned_total) as net, MAX(s.sale_date) as last')
            ->orderByDesc('net')->limit(15)->get();

        // En riesgo: venían seguido (2+ compras en el último año) y no vuelven hace más de N días.
        // Es una foto de hoy: no depende del período elegido.
        $today = today();
        $risk = $this->clientSales($companyId)->where('c.active', true)
            ->where('s.sale_date', '>=', $today->copy()->subYear())
            ->groupBy('c.id', 'c.full_name', 'c.phone')
            ->selectRaw('c.id, c.full_name as name, c.phone, COUNT(*) as visits, SUM(s.total - s.returned_total) as net, MAX(s.sale_date) as last')
            ->havingRaw('COUNT(*) >= 2 AND MAX(s.sale_date) < ?', [$today->copy()->subDays(self::CLIENT_RISK_DAYS)])
            ->orderByDesc('net')->limit(30)->get();

        return [
            'kpis' => [
                ['label' => 'Clientes atendidos', 'value' => $now['attended'], 'icon' => 'bi-people', 'color' => '#6366f1'],
                ['label' => 'Nuevos (primera compra)', 'value' => $now['new'], 'icon' => 'bi-person-plus', 'color' => '#ec4899'],
                ['label' => 'Recurrentes', 'value' => $now['recurring'], 'icon' => 'bi-arrow-repeat', 'color' => '#10b981'],
                ['label' => 'Gasto promedio por cliente', 'value' => $money($now['avg_spend']), 'icon' => 'bi-wallet2', 'color' => '#14b8a6'],
                ['label' => 'En riesgo', 'value' => $risk->count() >= 30 ? '30+' : $risk->count(), 'icon' => 'bi-exclamation-triangle', 'color' => $risk->isEmpty() ? '#10b981' : '#f59e0b'],
            ],
            'tables' => [
                [
                    'title' => 'Comparación con el período anterior (' . $prevFrom->format('d/m') . '–' . $prevTo->format('d/m') . ')',
                    'head' => ['Indicador', 'Ahora', 'Antes', 'Variación'],
                    'rows' => [
                        ['Clientes atendidos', $now['attended'], $prev['attended'], $this->delta($now['attended'], $prev['attended'])],
                        ['Nuevos (primera compra)', $now['new'], $prev['new'], $this->delta($now['new'], $prev['new'])],
                        ['Recurrentes', $now['recurring'], $prev['recurring'], $this->delta($now['recurring'], $prev['recurring'])],
                        ['Gasto promedio', $money($now['avg_spend']), $money($prev['avg_spend']), $this->delta($now['avg_spend'], $prev['avg_spend'])],
                        ['Visitas promedio', number_format($now['avg_visits'], 1), number_format($prev['avg_visits'], 1), $this->delta($now['avg_visits'], $prev['avg_visits'])],
                        ['Registrados', $now['registered'], $prev['registered'], $this->delta($now['registered'], $prev['registered'])],
                    ],
                ],
                [
                    'title' => 'Clientes que más gastaron',
                    'head' => ['Cliente', 'Visitas', 'Última visita', 'Total neto'],
                    'rows' => $top->map(fn ($r) => [$r->name, $r->visits, $date($r->last), $money($r->net)])->all(),
                ],
                [
                    'title' => 'Clientes en riesgo: frecuentes que no vienen hace más de ' . self::CLIENT_RISK_DAYS . ' días (al día de hoy)',
                    'wide' => true,
                    'head' => ['Cliente', 'Teléfono', 'Visitas (último año)', 'Última visita', 'Días sin venir', 'Gastado'],
                    'rows' => $risk->map(fn ($r) => [
                        $r->name, $r->phone ?: '—', $r->visits, $date($r->last),
                        (int) Carbon::parse($r->last)->startOfDay()->diffInDays($today), $money($r->net),
                    ])->all(),
                    // Para la app: cada fila abre el cliente para llamarle o escribirle por WhatsApp.
                    'contacts' => $risk->map(fn ($r) => $this->winBackContact((int) $r->id, $r->name, $r->phone, $companyId))->all(),
                ],
            ],
            'note' => 'Los montos son netos de devoluciones. «Clientes en riesgo» es la situación de hoy y no depende de las fechas elegidas: escríbeles para invitarlos a volver.',
        ];
    }

    protected function inventario(Carbon $from, Carbon $to): array
    {
        $productos = Product::where('active', true)->get();
        $valorCosto = $productos->sum(fn ($p) => (float) $p->current_stock * (float) $p->cost);
        $valorVenta = $productos->sum(fn ($p) => (float) $p->current_stock * (float) $p->price);
        $bajos = $productos->filter(fn ($p) => $p->isLowStock());

        return [
            'kpis' => [
                ['label' => 'Productos activos', 'value' => $productos->count(), 'icon' => 'bi-box', 'color' => '#f59e0b'],
                ['label' => 'Valor del stock (costo)', 'value' => number_format($valorCosto, 2), 'icon' => 'bi-cash-stack', 'color' => '#14b8a6'],
                ['label' => 'Stock bajo', 'value' => $bajos->count(), 'icon' => 'bi-exclamation-triangle', 'color' => $bajos->count() ? '#ef4444' : '#10b981'],
            ],
            'tables' => [
                [
                    'title' => 'Productos con stock bajo',
                    'head' => ['Producto', 'Stock', 'Minimo'],
                    'rows' => $bajos->take(15)->map(fn ($p) => [$p->name, rtrim(rtrim(number_format($p->current_stock, 2), '0'), '.'), rtrim(rtrim(number_format($p->min_stock, 2), '0'), '.')])->values()->all(),
                ],
                [
                    'title' => 'Movimientos del periodo',
                    'head' => ['Tipo', 'Movimientos', 'Cantidad total'],
                    'rows' => InventoryMovement::selectRaw('type, COUNT(*) as n, SUM(quantity) as cant')
                        ->whereBetween('movement_date', [$from, $to])
                        ->groupBy('type')->get()
                        ->map(fn ($r) => [InventoryMovement::TYPES[$r->type] ?? $r->type, $r->n, rtrim(rtrim(number_format($r->cant, 2), '0'), '.')])->all(),
                ],
                [
                    'title' => 'Valorizacion',
                    'head' => ['Concepto', 'Monto'],
                    'rows' => [
                        ['Valor a costo', number_format($valorCosto, 2)],
                        ['Valor a precio de venta', number_format($valorVenta, 2)],
                        ['Margen potencial', number_format($valorVenta - $valorCosto, 2)],
                    ],
                ],
            ],
        ];
    }

    /** Compras de un período: recibidas, devoluciones a proveedor y pagos de deudas. */
    protected function purchaseStats(Carbon $from, Carbon $to): array
    {
        $received = PurchaseOrder::where('status', 'recibida')->whereBetween('entry_date', [$from, $to]);
        $bought = (float) (clone $received)->sum('total');
        $returned = (float) \App\Models\PurchaseReturn::whereBetween('return_date', [$from, $to])->sum('total');

        return [
            'bought'   => $bought,
            'returned' => $returned,
            'net'      => $bought - $returned,
            'orders'   => (clone $received)->count(),
            'paid'     => (float) \App\Models\PayablePayment::whereBetween('paid_at', [$from, $to])->sum('amount'),
        ];
    }

    protected function compras(Carbon $from, Carbon $to): array
    {
        $now = $this->purchaseStats($from, $to);
        [$prevFrom, $prevTo] = $this->previousPeriod($from, $to);
        $prev = $this->purchaseStats($prevFrom, $prevTo);
        $money = fn ($n) => number_format((float) $n, 2);

        // Por proveedor: lo recibido menos lo devuelto en el período.
        // Se agrupa por nombre: hay órdenes viejas con el proveedor escrito a mano.
        $bySupplier = [];
        foreach (PurchaseOrder::where('status', 'recibida')->whereBetween('entry_date', [$from, $to])->with('provider')->get() as $o) {
            $key = $o->supplierDisplay();
            $bySupplier[$key] ??= ['name' => $key, 'orders' => 0, 'bought' => 0.0, 'returned' => 0.0];
            $bySupplier[$key]['orders']++;
            $bySupplier[$key]['bought'] += (float) $o->total;
        }
        foreach (\App\Models\PurchaseReturn::whereBetween('return_date', [$from, $to])->with('provider', 'order.provider')->get() as $r) {
            $key = $r->provider?->name ?? $r->order?->supplierDisplay() ?? '—';
            $bySupplier[$key] ??= ['name' => $key, 'orders' => 0, 'bought' => 0.0, 'returned' => 0.0];
            $bySupplier[$key]['returned'] += (float) $r->total;
        }
        $bySupplier = collect($bySupplier)->sortByDesc(fn ($s) => $s['bought'] - $s['returned'])->values();

        // Cuentas por pagar: foto de hoy (no depende del período).
        $payables = \App\Models\Payable::where('status', 'pending')->with(['provider', 'order'])->orderBy('due_date')->get()
            ->filter(fn ($p) => $p->balance() > 0);
        $owed = $payables->sum(fn ($p) => $p->balance());
        $overdue = $payables->filter(fn ($p) => $p->state() === 'overdue');
        $overdueTotal = $overdue->sum(fn ($p) => $p->balance());

        $payablesBySupplier = $payables->groupBy(fn ($p) => $p->supplierDisplay())->map(fn ($g, $supplier) => [
            'supplier' => $supplier,
            'count'    => $g->count(),
            'balance'  => $g->sum(fn ($p) => $p->balance()),
            'overdue'  => $g->filter(fn ($p) => $p->state() === 'overdue')->sum(fn ($p) => $p->balance()),
            // La próxima a vencer entre las que aún no vencieron.
            'next'     => $g->first(fn ($p) => $p->state() !== 'overdue')?->due_date,
        ])->sortByDesc('balance')->values();

        return [
            'kpis' => [
                ['label' => 'Comprado', 'value' => $money($now['bought']), 'icon' => 'bi-truck', 'color' => '#f97316'],
                ['label' => 'Devuelto a proveedores', 'value' => $money($now['returned']), 'icon' => 'bi-arrow-return-left', 'color' => '#f59e0b'],
                ['label' => 'Compra neta', 'value' => $money($now['net']), 'icon' => 'bi-cart-check', 'color' => '#0ea5e9'],
                ['label' => 'Por pagar (hoy)', 'value' => $money($owed), 'icon' => 'bi-wallet2', 'color' => '#6366f1'],
                ['label' => 'Vencido (hoy)', 'value' => $money($overdueTotal), 'icon' => 'bi-exclamation-triangle', 'color' => $overdueTotal > 0 ? '#ef4444' : '#10b981'],
                ['label' => 'Órdenes por recibir (hoy)', 'value' => PurchaseOrder::where('status', 'pendiente')->count(), 'icon' => 'bi-hourglass-split', 'color' => '#a855f7'],
            ],
            'tables' => [
                [
                    'title' => 'Comparación con el período anterior (' . $prevFrom->format('d/m') . '–' . $prevTo->format('d/m') . ')',
                    'head' => ['Indicador', 'Ahora', 'Antes', 'Variación'],
                    'rows' => [
                        ['Comprado', $money($now['bought']), $money($prev['bought']), $this->delta($now['bought'], $prev['bought'])],
                        ['Devuelto', $money($now['returned']), $money($prev['returned']), $this->delta($now['returned'], $prev['returned'])],
                        ['Compra neta', $money($now['net']), $money($prev['net']), $this->delta($now['net'], $prev['net'])],
                        ['Órdenes recibidas', $now['orders'], $prev['orders'], $this->delta($now['orders'], $prev['orders'])],
                        ['Pagado a proveedores', $money($now['paid']), $money($prev['paid']), $this->delta($now['paid'], $prev['paid'])],
                    ],
                ],
                [
                    'title' => 'Compras por proveedor',
                    'head' => ['Proveedor', 'Órdenes', 'Comprado', 'Devuelto', 'Neto'],
                    'rows' => $bySupplier->map(fn ($s) => [$s['name'], $s['orders'], $money($s['bought']), $money($s['returned']), $money($s['bought'] - $s['returned'])])->all(),
                ],
                [
                    'title' => 'Cuentas por pagar por proveedor (al día de hoy)',
                    'head' => ['Proveedor', 'Cuentas', 'Vencido', 'Próximo vencimiento', 'Saldo'],
                    'rows' => $payablesBySupplier->map(fn ($s) => [$s['supplier'], $s['count'], $money($s['overdue']), $s['next']?->format('d/m/Y') ?? '—', $money($s['balance'])])->all(),
                ],
                [
                    'title' => 'Cuentas vencidas (al día de hoy)',
                    'head' => ['Proveedor', 'Orden', 'Venció', 'Días vencida', 'Saldo'],
                    'rows' => $overdue->sortByDesc(fn ($p) => $p->daysOverdue())->take(30)->map(fn ($p) => [
                        $p->supplierDisplay(), $p->order?->entry_number ?? '—', $p->due_date->format('d/m/Y'), $p->daysOverdue(), $money($p->balance()),
                    ])->values()->all(),
                ],
            ],
            'note' => 'Compra neta = lo recibido menos lo devuelto a proveedores en el período. Las cuentas por pagar y las órdenes por recibir son la situación de hoy y no dependen de las fechas elegidas.',
        ];
    }

    protected function caja(Carbon $from, Carbon $to, int $companyId): array
    {
        $movements = fn () => \App\Support\BranchFilter::cashMovements(CashMovement::notTransfer()->live(), $this->branchId);
        $ingresos = (float) $movements()->where('type', 'ingreso')->whereBetween('movement_date', [$from, $to])->sum('amount');
        $egresos  = (float) $movements()->where('type', 'egreso')->whereBetween('movement_date', [$from, $to])->sum('amount');

        // Cuentas: saldo inicial, entradas, salidas y saldo final del período.
        // Las cuentas son de todo el salón: con una sucursal elegida no se muestran.
        $accountRows = $this->branchId ? [] : \App\Models\FinancialAccount::forCompany($companyId)->orderBy('name')->get()->map(function ($a) use ($from, $to) {
            $rows = $a->movements()->whereNull('voided_at')->whereDate('movement_date', '<=', $to->toDateString())->get();
            $opening = $rows->filter(fn ($m) => $m->movement_date->lt($from->copy()->startOfDay()))->sum(fn ($m) => $m->signedAmount());
            $period = $rows->filter(fn ($m) => !$m->movement_date->lt($from->copy()->startOfDay()));
            $in = $period->filter(fn ($m) => $m->isIn())->sum('amount');
            $out = $period->reject(fn ($m) => $m->isIn())->sum('amount');

            return [$a->name, number_format($opening, 2), number_format($in, 2), number_format($out, 2), number_format($opening + $in - $out, 2)];
        })->all();

        $arqueos = CashSession::with('register')
            ->where('status', 'closed')
            ->whereBetween('closed_at', [$from, $to])
            ->whereHas('register', fn ($q) => $this->onBranch($q->where('company_id', $companyId)))
            ->orderByDesc('closed_at')->limit(15)->get();

        return [
            'kpis' => [
                ['label' => 'Ingresos', 'value' => number_format($ingresos, 2), 'icon' => 'bi-arrow-down-circle', 'color' => '#10b981'],
                ['label' => 'Gastos', 'value' => number_format($egresos, 2), 'icon' => 'bi-arrow-up-circle', 'color' => '#ef4444'],
                ['label' => 'Balance', 'value' => number_format($ingresos - $egresos, 2), 'icon' => 'bi-wallet2', 'color' => ($ingresos - $egresos) >= 0 ? '#14b8a6' : '#ef4444'],
            ],
            'tables' => [
                [
                    'title' => 'Por categoria',
                    'head' => ['Categoria', 'Tipo', 'Total'],
                    'rows' => $movements()->selectRaw('category, type, SUM(amount) as monto')
                        ->whereBetween('movement_date', [$from, $to])
                        ->groupBy('category', 'type')->orderByDesc('monto')->get()
                        ->map(fn ($r) => [$r->category ?: 'Sin categoria', CashMovement::TYPES[$r->type] ?? $r->type, number_format($r->monto, 2)])->all(),
                ],
                ...($this->branchId ? [] : [[
                    'title' => 'Cuentas',
                    'head' => ['Cuenta', 'Saldo inicial', 'Entradas', 'Salidas', 'Saldo final'],
                    'rows' => $accountRows,
                ]]),
                [
                    'title' => 'Arqueos cerrados',
                    'head' => ['Caja', 'Cierre', 'Esperado', 'Contado', 'Diferencia'],
                    'rows' => $arqueos->map(fn ($s) => [
                        $s->register?->name ?? 'N/D',
                        optional($s->closed_at)->format('d/m/Y H:i'),
                        number_format($s->expected_amount, 2),
                        number_format($s->closing_amount, 2),
                        number_format($s->difference, 2),
                    ])->all(),
                ],
            ],
        ];
    }
}
