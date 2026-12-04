@extends('layouts.app')

@section('title', 'Sesión de caja')

@section('page')
@php
    $expected = $session->expectedBalance();
    $legacy = $session->isLegacyClose();
    // Un cierre anterior sumaba todas las formas de pago; los nuevos, solo el efectivo.
    $ingresos = $legacy ? (float) $session->movements->where('type', 'ingreso')->sum('amount') : $session->cashIncome();
    $egresos = $legacy ? (float) $session->movements->where('type', 'egreso')->sum('amount') : $session->cashExpense();
    $others = $legacy ? [] : $session->otherMethods();
    $setting = \App\Models\CompanySetting::current($session->register?->company_id);
    $byCount = $setting->countsByDenomination();
    $fmt = fn ($n) => rtrim(rtrim(number_format((float) $n, 2), '0'), '.');
    // Multimoneda: el cajón de cada moneda adicional (en esa moneda).
    $foreignCash = $legacy ? [] : $session->foreignCash();
@endphp
<div class="container-fluid" style="max-width: 1000px;">
    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
        <div>
            <h1 class="mb-1"><i class="bi bi-cash-stack"></i> {{ $session->register?->name }}</h1>
            <p class="text-muted mb-0">
                <span class="badge {{ $session->status === 'open' ? 'bg-success' : 'bg-secondary' }}">{{ $session->status === 'open' ? 'Abierta' : 'Cerrada' }}</span>
                · Abierta {{ optional($session->opened_at)->format('d/m/Y H:i') }}
                @if($session->closed_at) · Cerrada {{ $session->closed_at->format('d/m/Y H:i') }} @endif
            </p>
        </div>
        <a href="{{ route('cash-sessions.index') }}" class="btn btn-outline-secondary"><i class="bi bi-arrow-left"></i> Volver</a>
    </div>

    @if($errors->any())
        <div class="alert alert-danger"><ul class="mb-0 ps-3">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
    @endif

    {{-- Resumen --}}
    <div class="row g-3 mb-4">
        <div class="col-md-3"><div class="card border-0 shadow-sm h-100"><div class="card-body">
            <div class="text-muted small">Apertura</div><div class="fw-bold fs-5">{{ number_format($session->opening_amount, 2) }}</div>
        </div></div></div>
        <div class="col-md-3"><div class="card border-0 shadow-sm h-100"><div class="card-body">
            <div class="text-muted small">{{ $legacy ? 'Ingresos' : 'Ingresos en efectivo' }}</div><div class="fw-bold fs-5 text-success">+{{ number_format($ingresos, 2) }}</div>
        </div></div></div>
        <div class="col-md-3"><div class="card border-0 shadow-sm h-100"><div class="card-body">
            <div class="text-muted small">{{ $legacy ? 'Egresos' : 'Egresos en efectivo' }}</div><div class="fw-bold fs-5 text-danger">-{{ number_format($egresos, 2) }}</div>
        </div></div></div>
        <div class="col-md-3"><div class="card border-0 shadow-sm h-100"><div class="card-body">
            <div class="text-muted small">{{ $legacy ? 'Saldo esperado' : 'Efectivo esperado' }}</div><div class="fw-bold fs-5">{{ number_format($expected, 2) }}</div>
        </div></div></div>
    </div>

    @if(!empty($foreignCash))
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-body">
                <h6 class="fw-bold mb-1"><i class="bi bi-currency-exchange"></i> Efectivo en otras monedas</h6>
                <p class="small text-muted mb-2">Cada moneda tiene su propio cajón: se cuenta aparte, en esa moneda.</p>
                <table class="table table-sm align-middle mb-0">
                    <thead><tr><th>Moneda</th><th class="text-end">Fondo</th><th class="text-end">Entradas</th><th class="text-end">Salidas</th><th class="text-end">Esperado</th>@if($session->status === 'closed')<th class="text-end">Contado</th><th class="text-end">Diferencia</th>@endif</tr></thead>
                    <tbody>
                        @foreach($foreignCash as $c => $r)
                            <tr>
                                <td class="fw-semibold">{{ $c }}</td>
                                <td class="text-end">{{ $r['symbol'] }} {{ number_format($r['opening'], 2) }}</td>
                                <td class="text-end text-success">+{{ number_format($r['in'], 2) }}</td>
                                <td class="text-end text-danger">-{{ number_format($r['out'], 2) }}</td>
                                <td class="text-end fw-semibold">{{ $r['symbol'] }} {{ number_format($r['expected'], 2) }}</td>
                                @if($session->status === 'closed')
                                    <td class="text-end">{{ $r['counted'] === null ? '—' : $r['symbol'] . ' ' . number_format($r['counted'], 2) }}</td>
                                    <td class="text-end fw-semibold {{ $r['difference'] === null ? '' : (abs($r['difference']) < 0.01 ? 'text-success' : 'text-danger') }}">
                                        {{ $r['difference'] === null ? 'sin contar' : (abs($r['difference']) < 0.01 ? 'cuadra' : ($r['difference'] > 0 ? 'sobran ' : 'faltan ') . number_format(abs($r['difference']), 2)) }}
                                    </td>
                                @endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    @if(!empty($others))
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-body">
                <h6 class="fw-bold mb-1"><i class="bi bi-credit-card"></i> Otras formas de pago</h6>
                <p class="small text-muted mb-2">No entran en el conteo de efectivo. Las que tienen cuenta destino ya se registraron en esa cuenta.</p>
                <table class="table table-sm align-middle mb-0">
                    <thead><tr><th>Forma</th><th class="text-end">Ingresos</th><th class="text-end">Egresos</th><th class="text-end">Neto</th></tr></thead>
                    <tbody>
                        @foreach($others as $o)
                            <tr><td>{{ $o['method'] }}@if(!empty($o['account']))<span class="text-muted small"> → {{ $o['account'] }}</span>@endif</td><td class="text-end text-success">{{ number_format($o['in'], 2) }}</td><td class="text-end text-danger">{{ number_format($o['out'], 2) }}</td><td class="text-end fw-semibold">{{ number_format($o['net'], 2) }}@if(!empty($o['fx']))<div class="small text-muted fw-normal">{{ $o['fx']['symbol'] }} {{ number_format($o['fx']['net'], 2) }}</div>@endif</td></tr>
                        @endforeach
                    </tbody>
                    <tfoot><tr><th>Total</th><th></th><th></th><th class="text-end">{{ number_format(array_sum(array_column($others, 'net')), 2) }}</th></tr></tfoot>
                </table>
            </div>
        </div>
    @endif

    @if($session->status === 'closed')
        <div class="alert {{ abs($session->difference) < 0.01 ? 'alert-success' : 'alert-warning' }}">
            <strong>Arqueo:</strong> Contado {{ number_format($session->closing_amount, 2) }} ·
            Esperado {{ number_format($session->expected_amount, 2) }} ·
            Diferencia <strong>{{ number_format($session->difference, 2) }}</strong>
            {{ abs($session->difference) < 0.01 ? '(cuadra)' : ($session->difference < 0 ? '(faltante)' : '(sobrante)') }}
            @if($legacy)<div class="small mt-1">Cerrada antes de contar solo el efectivo: el esperado incluye todas las formas de pago.</div>@endif
            @if(!empty($session->closing_count))
                <div class="small mt-1">Conteo: {{ collect($session->closing_count)->map(fn ($c) => $c['qty'] . ' × ' . $fmt($c['value']))->implode(' · ') }}</div>
            @endif
        </div>
    @endif

    <div class="row g-4">
        {{-- Movimientos --}}
        <div class="col-lg-7">
            <div class="card border-0 shadow-sm">
                <div class="card-body p-0">
                    <div class="p-3"><h6 class="fw-bold mb-0"><i class="bi bi-arrow-left-right"></i> Movimientos</h6></div>
                    <div class="table-responsive">
                        <table class="table align-middle mb-0">
                            <thead class="table-light"><tr><th class="ps-3">Concepto</th><th>Método</th><th class="text-end pe-3">Monto</th></tr></thead>
                            <tbody>
                                @forelse($session->movements as $m)
                                    <tr>
                                        <td class="ps-3">{{ $m->concept }}<br><small class="text-muted">{{ $m->created_at->format('d/m H:i') }}</small></td>
                                        <td>{{ \App\Models\PaymentMethod::label($m->payment_method) }}</td>
                                        <td class="text-end pe-3 fw-semibold {{ $m->type === 'ingreso' ? 'text-success' : 'text-danger' }}">
                                            {{ $m->type === 'ingreso' ? '+' : '-' }}{{ number_format($m->amount, 2) }}
                                            @if($m->fx_currency)<div class="small text-muted fw-normal">{{ $setting->symbolFor($m->fx_currency) }} {{ number_format((float) $m->fx_amount, 2) }}</div>@endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="3" class="text-center py-4 text-muted">Sin movimientos.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        {{-- Acciones (solo si abierta) --}}
        <div class="col-lg-5">
            @if($session->status === 'open')
                <div class="card border-0 shadow-sm mb-4">
                    <div class="card-body p-4">
                        <h6 class="fw-bold mb-3"><i class="bi bi-plus-circle"></i> Registrar movimiento</h6>
                        <form action="{{ route('cash-sessions.movements', $session) }}" method="POST">
                            @csrf
                            <div class="mb-2">
                                <label class="form-label small">Tipo</label>
                                <select name="type" class="form-select">
                                    <option value="ingreso">Ingreso</option>
                                    <option value="egreso">Egreso</option>
                                </select>
                            </div>
                            <div class="mb-2">
                                <label class="form-label small">Monto</label>
                                <input type="number" step="0.01" min="0.01" name="amount" class="form-control no-uppercase" required>
                            </div>
                            <div class="mb-2">
                                <label class="form-label small">Concepto</label>
                                <input type="text" name="concept" class="form-control" required>
                            </div>
                            <div class="mb-3">
                                <label class="form-label small">Método</label>
                                <select name="payment_method" class="form-select">
                                    @foreach(\App\Models\PaymentMethod::optionsFor() as $code => $label)
                                        <option value="{{ $code }}">{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <button class="btn btn-outline-primary w-100" type="submit">Agregar movimiento</button>
                        </form>
                    </div>
                </div>

                <div class="card border-0 shadow-sm">
                    <div class="card-body p-4">
                        <h6 class="fw-bold mb-3"><i class="bi bi-lock"></i> Cerrar caja (arqueo)</h6>
                        <form action="{{ route('cash-sessions.close', $session) }}" method="POST" onsubmit="return confirm('¿Cerrar la caja? Esta acción no se puede deshacer.')">
                            @csrf
                            <div class="mb-2">
                                <div class="small text-muted mb-1">Efectivo esperado: <strong>{{ number_format($expected, 2) }}</strong></div>
                                @if($byCount)
                                    <label class="form-label small">Cuenta los billetes y monedas</label>
                                    <table class="table table-sm align-middle mb-1" id="cash-count">
                                        @foreach($setting->denominations() as $d)
                                            <tr>
                                                <td class="small">{{ $d['kind'] === 'billete' ? 'Billete' : 'Moneda' }} de {{ $fmt($d['value']) }}</td>
                                                <td style="width: 110px;"><input type="number" min="0" step="1" inputmode="numeric" class="form-control form-control-sm no-uppercase text-end js-qty" name="count[{{ $d['value'] }}]" data-value="{{ $d['value'] }}" placeholder="0"></td>
                                            </tr>
                                        @endforeach
                                    </table>
                                    <div class="d-flex justify-content-between small"><span>Total contado</span><strong id="count-total">0.00</strong></div>
                                    <div class="d-flex justify-content-between small"><span>Diferencia</span><strong id="count-diff"></strong></div>
                                    <script>
                                        (function () {
                                            var expected = Math.round({{ $expected }} * 100);
                                            var inputs = document.querySelectorAll('#cash-count .js-qty');
                                            function money(c) { return (c / 100).toFixed(2); }
                                            function update() {
                                                var cents = 0;
                                                inputs.forEach(function (i) { cents += Math.round(parseFloat(i.dataset.value) * 100) * (parseInt(i.value, 10) || 0); });
                                                var diff = cents - expected;
                                                document.getElementById('count-total').textContent = money(cents);
                                                var el = document.getElementById('count-diff');
                                                el.textContent = diff === 0 ? 'Exacto' : (diff > 0 ? 'Sobrante ' : 'Faltante ') + money(Math.abs(diff));
                                                el.className = diff === 0 ? 'text-success' : 'text-danger';
                                            }
                                            inputs.forEach(function (i) { i.addEventListener('input', update); });
                                            update();
                                        })();
                                    </script>
                                @else
                                    <label class="form-label small">Efectivo contado</label>
                                    <input type="number" step="0.01" min="0" name="closing_amount" class="form-control no-uppercase" value="{{ number_format($expected, 2, '.', '') }}" required>
                                    <small class="text-muted">Solo el efectivo: las demás formas de pago no se cuentan.</small>
                                @endif
                            </div>
                            @foreach($foreignCash as $c => $r)
                                <div class="mb-2">
                                    <label class="form-label small mb-1">Efectivo contado en {{ $c }} <span class="text-muted">· esperado {{ $r['symbol'] }} {{ number_format($r['expected'], 2) }}</span></label>
                                    <div class="input-group input-group-sm">
                                        <span class="input-group-text">{{ $r['symbol'] }}</span>
                                        <input type="number" step="0.01" min="0" name="foreign[{{ $c }}]" class="form-control no-uppercase text-end" value="{{ old('foreign.' . $c, number_format($r['expected'], 2, '.', '')) }}" required>
                                    </div>
                                </div>
                            @endforeach
<div class="mb-3">
                                <label class="form-label small">Notas de cierre</label>
                                <textarea name="notes" rows="2" class="form-control"></textarea>
                            </div>
                            <button class="btn btn-danger w-100" type="submit"><i class="bi bi-lock"></i> Cerrar caja</button>
                        </form>
                    </div>
                </div>
            @endif
        </div>
    </div>
</div>
@endsection
