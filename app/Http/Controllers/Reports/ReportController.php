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

        $type = $request->input('type');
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

    /** Reportes que puede ver el usuario: módulo en el plan + permiso. Lo usa también la app. */
    public function availableFor(\App\Models\User $user, \App\Models\Company $company): array
    {
        $can = fn (string $feature, string $perm) => $company->planAllows($feature)
            && ($user->is_super_admin || $user->hasPermissionInCompany($perm, $company));

        // Con la sucursal fija no se ofrecen los reportes que son de todo el salón.
        $locked = \App\Support\BranchFilter::locked($company->id) !== null;

        return array_filter([
            'ventas'     => $can('sales', 'sales.view') ? 'Ventas' : null,
            'servicios'  => $can('catalog', 'services.view') ? 'Servicios' : null,
            'clientes'   => $can('crm', 'clients.view') ? 'Clientes' : null,
            'inventario' => $can('inventory', 'stock.view') ? 'Inventario' : null,
            'compras'    => !$locked && $can('purchasing', 'purchases.view') ? 'Compras' : null,
            'personal'   => $can('sales', 'sales.view') && ($user->is_super_admin || $user->hasPermissionInCompany('personal.view', $company)) ? 'Personal' : null,
            'caja'       => $can('finance', 'cash.view') ? 'Caja' : null,
            'analisis'   => $can('sales', 'sales.view') ? 'Análisis' : null,
            'ganancias'  => $can('sales', 'sales.view') && $can('finance', 'cash.view') ? 'Ganancias' : null,
            'finanzas'   => !$locked && $can('finance', 'cash.view') && $can('finance', 'accounts.view') ? 'Finanzas' : null,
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
            'clientes'   => $this->clientes($from, $to),
            'inventario' => $this->inventario($from, $to),
            'compras'    => $this->compras($from, $to),
            'personal'   => $this->personal($from, $to, $companyId),
            'caja'       => $this->caja($from, $to, $companyId),
            'ganancias'  => $this->profitTables($from, $to, $companyId),
            'finanzas'   => $this->financeTables($from, $to, $companyId),
            'analisis'   => $this->analisis($from, $to),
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
            'clientes' => 'Los clientes son de todo el salón: «Clientes nuevos» y «Clientes totales» no se separan por sucursal.',
            'analisis' => '«Clientes nuevos» es de todo el salón.',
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

    /**
     * Análisis: el período contra el anterior de igual duración, días y horas
     * con más ventas, y lo que vendió cada profesional.
     */
    protected function analisis(Carbon $from, Carbon $to): array
    {
        $days = $from->diffInDays($to) + 1;
        $prevFrom = $from->copy()->subDays($days);
        $prevTo = $from->copy()->subSecond();

        $stats = function (Carbon $a, Carbon $b) {
            $sales = $this->onBranch(Sale::where('status', 'completada')->whereBetween('sale_date', [$a, $b]));
            $total = (float) (clone $sales)->sum('total') - (float) $this->returns()->whereBetween('return_date', [$a, $b])->sum('total');
            $count = (clone $sales)->count();
            $appts = $this->onBranch(Appointment::whereBetween('starts_at', [$a, $b]));
            $apptCount = (clone $appts)->count();
            $lost = (clone $appts)->whereIn('status', ['cancelada', 'no_show'])->count();

            return [
                'total'   => $total,
                'count'   => $count,
                'ticket'  => $count ? $total / $count : 0,
                'clients' => (clone $sales)->whereNotNull('client_id')->distinct()->count('client_id'),
                'new'     => Client::whereBetween('created_at', [$a, $b])->count(),
                'appts'   => $apptCount,
                'lost'    => $apptCount ? $lost * 100 / $apptCount : 0,
            ];
        };
        $now = $stats($from, $to);
        $prev = $stats($prevFrom, $prevTo);
        $delta = fn (float $a, float $b) => $b == 0.0 ? ($a > 0 ? 'nuevo' : '—') : (($a >= $b ? '+' : '') . number_format(($a - $b) * 100 / $b, 1) . ' %');
        $money = fn ($n) => number_format((float) $n, 2);

        $weekdays = [1 => 'Domingo', 'Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado'];
        $base = fn () => $this->onBranch(Sale::where('status', 'completada')->whereBetween('sale_date', [$from, $to]));

        return [
            'kpis' => [
                ['label' => 'Ventas netas vs anterior', 'value' => $delta($now['total'], $prev['total']), 'icon' => 'bi-graph-up-arrow', 'color' => $now['total'] >= $prev['total'] ? '#10b981' : '#ef4444'],
                ['label' => 'Ticket promedio', 'value' => $money($now['ticket']), 'icon' => 'bi-receipt', 'color' => '#6366f1'],
                ['label' => 'Clientes atendidos', 'value' => $now['clients'], 'icon' => 'bi-people', 'color' => '#ec4899'],
                ['label' => 'Citas perdidas', 'value' => number_format($now['lost'], 1) . ' %', 'icon' => 'bi-calendar-x', 'color' => $now['lost'] > 15 ? '#ef4444' : '#f59e0b'],
            ],
            'tables' => [
                [
                    'title' => 'Comparación con el período anterior (' . $prevFrom->format('d/m') . '–' . $prevTo->format('d/m') . ')',
                    'head' => ['Indicador', 'Ahora', 'Antes', 'Variación'],
                    'rows' => [
                        ['Ventas netas', $money($now['total']), $money($prev['total']), $delta($now['total'], $prev['total'])],
                        ['N. de ventas', $now['count'], $prev['count'], $delta($now['count'], $prev['count'])],
                        ['Ticket promedio', $money($now['ticket']), $money($prev['ticket']), $delta($now['ticket'], $prev['ticket'])],
                        ['Clientes atendidos', $now['clients'], $prev['clients'], $delta($now['clients'], $prev['clients'])],
                        ['Clientes nuevos', $now['new'], $prev['new'], $delta($now['new'], $prev['new'])],
                        ['Citas', $now['appts'], $prev['appts'], $delta($now['appts'], $prev['appts'])],
                        ['Canceladas o no asistió', number_format($now['lost'], 1) . ' %', number_format($prev['lost'], 1) . ' %', ''],
                    ],
                ],
                [
                    'title' => 'Ventas por día de la semana',
                    'head' => ['Día', 'Ventas', 'Total'],
                    'rows' => $base()->selectRaw('DAYOFWEEK(sale_date) as d, COUNT(*) as n, SUM(total) as monto')
                        ->groupBy('d')->orderByDesc('monto')->get()
                        ->map(fn ($r) => [$weekdays[(int) $r->d] ?? $r->d, $r->n, $money($r->monto)])->all(),
                ],
                [
                    'title' => 'Horas con más ventas',
                    'head' => ['Hora', 'Ventas', 'Total'],
                    'rows' => $base()->selectRaw('HOUR(created_at) as h, COUNT(*) as n, SUM(total) as monto')
                        ->groupBy('h')->orderByDesc('n')->limit(8)->get()
                        ->map(fn ($r) => [sprintf('%02d:00 – %02d:59', $r->h, $r->h), $r->n, $money($r->monto)])->all(),
                ],
                [
                    'title' => 'Ventas por profesional',
                    'head' => ['Profesional', 'Servicios', 'Total'],
                    'rows' => SaleItem::selectRaw('personal_id, SUM(CASE WHEN service_id IS NOT NULL THEN quantity ELSE 0 END) as servicios, SUM(total) as monto')
                        ->whereNotNull('personal_id')
                        ->whereHas('sale', fn ($q) => $this->onBranch($q->where('status', 'completada')->whereBetween('sale_date', [$from, $to])))
                        ->groupBy('personal_id')->orderByDesc('monto')->with('specialist')->limit(15)->get()
                        ->map(fn ($r) => [$r->specialist?->full_name ?? 'N/D', rtrim(rtrim(number_format($r->servicios, 2), '0'), '.'), $money($r->monto)])->all(),
                ],
            ],
        ];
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

        return [
            'kpis' => [
                ['label' => 'Total vendido', 'value' => number_format($total, 2), 'icon' => 'bi-cash-coin', 'color' => '#14b8a6'],
                ['label' => 'Devoluciones', 'value' => number_format($returned, 2), 'icon' => 'bi-arrow-return-left', 'color' => '#f59e0b'],
                ['label' => 'Neto', 'value' => number_format($total - $returned, 2), 'icon' => 'bi-cash-stack', 'color' => '#0ea5e9'],
                ['label' => 'N. de ventas', 'value' => $count, 'icon' => 'bi-receipt', 'color' => '#6366f1'],
                ['label' => 'Ticket promedio', 'value' => number_format($count ? $total / $count : 0, 2), 'icon' => 'bi-graph-up', 'color' => '#10b981'],
            ],
            'tables' => [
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

    protected function clientes(Carbon $from, Carbon $to): array
    {
        $nuevos = Client::whereBetween('created_at', [$from, $to])->count();

        $top = Sale::selectRaw('client_id, COUNT(*) as n, SUM(total) as monto')
            ->where('status', 'completada')->whereNotNull('client_id')
            ->whereBetween('sale_date', [$from, $to])
            ->when($this->branchId, fn ($q) => $q->where('branch_id', $this->branchId))
            ->groupBy('client_id')->orderByDesc('monto')->with('client')->limit(15)->get();

        return [
            'kpis' => [
                ['label' => 'Clientes nuevos', 'value' => $nuevos, 'icon' => 'bi-person-plus', 'color' => '#ec4899'],
                ['label' => 'Clientes totales', 'value' => Client::count(), 'icon' => 'bi-people', 'color' => '#6366f1'],
                ['label' => 'Clientes que compraron', 'value' => $top->count(), 'icon' => 'bi-bag-check', 'color' => '#10b981'],
            ],
            'tables' => [
                [
                    'title' => 'Clientes que mas gastaron',
                    'head' => ['Cliente', 'Compras', 'Total'],
                    'rows' => $top->map(fn ($r) => [$r->client?->full_name ?? 'N/D', $r->n, number_format($r->monto, 2)])->all(),
                ],
            ],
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

    protected function compras(Carbon $from, Carbon $to): array
    {
        $base = fn () => PurchaseOrder::where('status', 'recibida')->whereBetween('entry_date', [$from, $to]);

        $total = (float) $base()->sum('total');

        return [
            'kpis' => [
                ['label' => 'Total comprado', 'value' => number_format($total, 2), 'icon' => 'bi-truck', 'color' => '#f97316'],
                ['label' => 'Ordenes recibidas', 'value' => $base()->count(), 'icon' => 'bi-box-arrow-in-down', 'color' => '#6366f1'],
                ['label' => 'Ordenes pendientes', 'value' => PurchaseOrder::where('status', 'pendiente')->count(), 'icon' => 'bi-hourglass-split', 'color' => '#f59e0b'],
            ],
            'tables' => [
                [
                    'title' => 'Compras por proveedor',
                    'head' => ['Proveedor', 'Ordenes', 'Total'],
                    'rows' => $base()->selectRaw('supplier_id, COUNT(*) as n, SUM(total) as monto')
                        ->groupBy('supplier_id')->orderByDesc('monto')->with('provider')->get()
                        ->map(fn ($r) => [$r->provider?->name ?? 'N/D', $r->n, number_format($r->monto, 2)])->all(),
                ],
            ],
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
