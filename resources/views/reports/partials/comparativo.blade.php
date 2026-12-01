{{--
    Gráficos comparativos (los mismos de la app › Análisis) para Ventas, Servicios y Personal.
    Recibe $analysis (AnalysisReport::series() o ::personal()), $type y $currency.
    Comparan la semana y el mes hasta hoy contra el mismo tramo anterior:
    no dependen del filtro de fechas de arriba.
--}}
@php
    $countLabel = match ($type) {
        'ventas' => 'N.º de ventas',
        'personal' => 'Servicios',
        default => 'Cantidad',
    };
    $hoursTitle = $type === 'ventas' ? 'Horas con más ventas (este mes)' : null;
@endphp

<div class="card border-0 shadow-sm mb-4 cmp-card">
    <div class="card-body">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <div>
                <h6 class="fw-bold mb-0"><i class="bi bi-graph-up-arrow"></i> Comparativo</h6>
                <div class="small text-muted">Semana y mes hasta hoy, contra el mismo tramo del período anterior. No depende de las fechas de arriba.</div>
            </div>
            <div class="btn-group btn-group-sm cmp-toggle" role="group" aria-label="Ver por">
                <button type="button" class="btn btn-outline-primary active" data-by="amount">Monto ({{ $currency }})</button>
                <button type="button" class="btn btn-outline-primary" data-by="count">{{ $countLabel }}</button>
            </div>
        </div>

        <div class="row g-3 mb-3">
            @foreach(['week' => 'Semana', 'month' => 'Mes'] as $key => $label)
                <div class="col-sm-6">
                    <div class="cmp-kpi">
                        <div class="small text-muted">{{ $label }}</div>
                        <div class="cmp-kpi-value" data-kpi="{{ $key }}">—</div>
                        <div class="small" data-delta="{{ $key }}"></div>
                    </div>
                </div>
            @endforeach
        </div>

        @if($type === 'personal' && empty($analysis['people']))
            <div class="text-center text-muted py-4"><i class="bi bi-people fs-3 d-block mb-1"></i>Sin ventas del personal en este período.</div>
        @else
            <div class="row g-3">
                @if($type === 'personal')
                    <div class="col-lg-6"><div class="cmp-chart"><div class="cmp-title">Semana anterior vs. actual</div><div class="cmp-canvas"><canvas id="cmp-people-week"></canvas></div></div></div>
                    <div class="col-lg-6"><div class="cmp-chart"><div class="cmp-title">Mes anterior vs. actual</div><div class="cmp-canvas"><canvas id="cmp-people-month"></canvas></div></div></div>
                @else
                    <div class="col-lg-6"><div class="cmp-chart"><div class="cmp-title">Semana anterior vs. actual (por día)</div><div class="cmp-canvas"><canvas id="cmp-by-day"></canvas></div></div></div>
                    <div class="col-lg-6"><div class="cmp-chart"><div class="cmp-title">Comparativa semanal (últimas 8)</div><div class="cmp-canvas"><canvas id="cmp-weeks"></canvas></div></div></div>
                    <div class="col-lg-6"><div class="cmp-chart"><div class="cmp-title">Comparativa mensual (últimos 6)</div><div class="cmp-canvas"><canvas id="cmp-months"></canvas></div></div></div>
                    @if($hoursTitle && !empty($analysis['hours']))
                        <div class="col-lg-6"><div class="cmp-chart"><div class="cmp-title">{{ $hoursTitle }}</div><div class="cmp-canvas"><canvas id="cmp-hours"></canvas></div></div></div>
                    @endif
                @endif
            </div>

            @if($type === 'personal')
                <div class="table-responsive mt-3">
                    <table class="table table-sm align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th class="ps-3">Profesional (este mes)</th>
                                <th class="text-end">Servicios</th>
                                @if(collect($analysis['people'])->contains(fn ($p) => $p['commissions'] !== null))<th class="text-end">Comisiones</th>@endif
                                <th class="text-end">Vendido</th>
                                <th class="text-end pe-3">vs. mes anterior</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($analysis['people'] as $i => $p)
                                <tr>
                                    <td class="ps-3 fw-semibold">{{ $p['name'] }}</td>
                                    <td class="text-end">{{ rtrim(rtrim(number_format($p['month']['count'], 2), '0'), '.') }}</td>
                                    @if($p['commissions'] !== null)<td class="text-end">{{ $currency }} {{ number_format($p['commissions'], 2) }}</td>@endif
                                    <td class="text-end fw-semibold">{{ $currency }} {{ number_format($p['month']['amount'], 2) }}</td>
                                    <td class="text-end pe-3" data-person-delta="{{ $i }}"></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        @endif
    </div>
</div>

@push('styles')
<style>
    .cmp-kpi { border: 1px solid #f0e2e9; border-radius: 10px; padding: 12px 14px; height: 100%; }
    .cmp-kpi-value { font-size: 1.5rem; font-weight: 800; color: #a85585; line-height: 1.2; }
    .cmp-chart { border: 1px solid #f0e2e9; border-radius: 10px; padding: 12px 14px; height: 100%; }
    .cmp-title { font-weight: 700; font-size: .9rem; margin-bottom: 8px; }
    .cmp-canvas { position: relative; height: 230px; }
    .cmp-up { color: #10b981; }
    .cmp-down { color: #ef4444; }
    @media print { .cmp-toggle { display: none !important; } }
</style>
@endpush

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script>
(function () {
    var data = @json($analysis);
    var type = @json($type);
    var currency = @json($currency);
    var by = 'amount';
    var charts = [];
    var NOW = '#a85585', PREV = '#f6cfe0', ROSE = '#cf7f92';

    function key() { return by; }
    function prevKey() { return by === 'amount' ? 'prev_amount' : 'prev_count'; }
    function num(v) { return Number(v) || 0; }
    function fmt(v) {
        v = num(v);
        if (by === 'amount') return currency + ' ' + v.toLocaleString('es', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        return v === Math.round(v) ? String(v) : v.toFixed(1);
    }
    function short(v) {
        v = num(v);
        if (Math.abs(v) >= 1e6) return (v / 1e6).toFixed(1) + 'M';
        if (Math.abs(v) >= 1e3) return (v / 1e3).toFixed(1) + 'k';
        return v === Math.round(v) ? String(v) : v.toFixed(1);
    }
    function delta(now, prev, long) {
        if (!prev) return '<span class="text-muted">' + (now > 0 ? 'Sin dato anterior' : 'Sin movimiento') + '</span>';
        var change = (now - prev) * 100 / Math.abs(prev);
        var up = change >= 0;
        return '<span class="' + (up ? 'cmp-up' : 'cmp-down') + '"><i class="bi bi-graph-' + (up ? 'up' : 'down') + '-arrow"></i> '
            + (up ? '+' : '') + change.toFixed(0) + '%' + (long ? ' vs anterior' : '') + '</span>';
    }
    function first(name) { return String(name).split(' ')[0]; }

    function bar(id, labels, sets, horizontal) {
        var el = document.getElementById(id);
        if (!el) return;
        charts.push(new Chart(el, {
            type: 'bar',
            data: { labels: labels, datasets: sets.map(function (s) {
                return { label: s.label, data: s.data, backgroundColor: s.color, borderRadius: 4, maxBarThickness: 34 };
            }) },
            options: {
                indexAxis: horizontal ? 'y' : 'x',
                maintainAspectRatio: false,
                plugins: {
                    legend: { display: sets.length > 1, position: 'bottom', labels: { boxWidth: 12, boxHeight: 12 } },
                    tooltip: { callbacks: { label: function (c) { return (c.dataset.label ? c.dataset.label + ': ' : '') + fmt(c.raw); } } }
                },
                scales: {
                    x: horizontal ? { beginAtZero: true, ticks: { callback: function (v) { return short(v); } } } : { grid: { display: false } },
                    y: horizontal ? { grid: { display: false } } : { beginAtZero: true, ticks: { callback: function (v) { return short(v); } } }
                }
            }
        }));
    }

    function render() {
        charts.forEach(function (c) { c.destroy(); });
        charts = [];
        var k = key(), pk = prevKey();

        ['week', 'month'].forEach(function (p) {
            var row = data.kpis[p];
            document.querySelector('[data-kpi="' + p + '"]').textContent = fmt(row[k]);
            document.querySelector('[data-delta="' + p + '"]').innerHTML = delta(num(row[k]), num(row[pk]), true);
        });

        if (typeof Chart === 'undefined') return;

        if (type === 'personal') {
            var people = (data.people || []).slice(0, 8);
            var names = people.map(function (p) { return first(p.name); });
            bar('cmp-people-week', names, [
                { label: 'Semana anterior', color: PREV, data: people.map(function (p) { return num(p.week[pk]); }) },
                { label: 'Semana actual', color: NOW, data: people.map(function (p) { return num(p.week[k]); }) }
            ]);
            bar('cmp-people-month', names, [
                { label: 'Mes anterior', color: PREV, data: people.map(function (p) { return num(p.month[pk]); }) },
                { label: 'Mes actual', color: NOW, data: people.map(function (p) { return num(p.month[k]); }) }
            ]);
            (data.people || []).forEach(function (p, i) {
                var cell = document.querySelector('[data-person-delta="' + i + '"]');
                if (cell) cell.innerHTML = delta(num(p.month[k]), num(p.month[pk]), false);
            });
            return;
        }

        bar('cmp-by-day', data.by_day.map(function (r) { return r.label; }), [
            { label: 'Semana anterior', color: PREV, data: data.by_day.map(function (r) { return num(r[pk]); }) },
            { label: 'Semana actual', color: NOW, data: data.by_day.map(function (r) { return num(r[k]); }) }
        ]);
        bar('cmp-weeks', data.weeks.map(function (r) { return r.label; }), [{ label: '', color: NOW, data: data.weeks.map(function (r) { return num(r[k]); }) }]);
        bar('cmp-months', data.months.map(function (r) { return r.label; }), [{ label: '', color: NOW, data: data.months.map(function (r) { return num(r[k]); }) }]);
        if (data.hours) {
            var hours = data.hours.slice().sort(function (a, b) { return num(b[k]) - num(a[k]); });
            bar('cmp-hours', hours.map(function (r) { return r.label; }), [{ label: '', color: ROSE, data: hours.map(function (r) { return num(r[k]); }) }], true);
        }
    }

    document.querySelectorAll('.cmp-toggle [data-by]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            by = btn.dataset.by;
            document.querySelectorAll('.cmp-toggle [data-by]').forEach(function (b) { b.classList.toggle('active', b === btn); });
            render();
        });
    });

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', render); else render();
})();
</script>
@endpush
