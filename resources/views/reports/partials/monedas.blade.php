{{-- Finanzas › Por moneda. Recibe $finance (CurrencyHoldings::build) y $setting. --}}
@php
    $money = fn ($n) => $setting->money($n);
    $amt = fn ($symbol, $n) => $symbol . ' ' . number_format((float) $n, 2);
    $list = $finance['currencies'];
@endphp

<div class="card border-0 shadow-sm mb-3 cur-hero">
    <div class="card-body d-flex flex-wrap justify-content-between align-items-center gap-3">
        <div>
            <div class="text-muted small">Todo el dinero, hoy, en {{ $finance['base'] }}</div>
            <div class="fs-2 fw-bold" data-test="grand-total">{{ $money($finance['grand_total']) }}</div>
            <div class="small text-muted">Cada moneda convertida con su tipo de cambio de hoy (o el último cargado).</div>
        </div>
        <div class="d-flex flex-wrap gap-2">
            @foreach($list as $c)
                <span class="cur-chip"><strong>{{ $amt($c['symbol'], $c['total']) }}</strong> <span class="text-muted">{{ $c['currency'] }}</span></span>
            @endforeach
        </div>
    </div>
</div>

@if($finance['missing'])
    <div class="alert alert-warning small"><i class="bi bi-exclamation-triangle"></i>
        Falta el tipo de cambio de {{ implode(', ', $finance['missing']) }}: no entra en el total. Cárgalo en Finanzas › Tipos de cambio.
    </div>
@endif

<div class="row g-3">
    @foreach($list as $c)
        <div class="col-lg-6">
            <div class="card border-0 shadow-sm h-100 cur-card {{ $c['is_base'] ? 'is-base' : '' }}">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-start mb-2">
                        <div>
                            <span class="badge cur-code">{{ $c['currency'] }}</span>
                            <span class="fw-semibold ms-1">{{ $c['name'] }}</span>
                            @if($c['is_base'])<span class="small text-muted"> · moneda base</span>@endif
                        </div>
                        <div class="text-end">
                            <div class="fs-4 fw-bold">{{ $amt($c['symbol'], $c['total']) }}</div>
                            @unless($c['is_base'])
                                @if($c['equivalent'] !== null)
                                    <div class="small text-muted">≈ {{ $money($c['equivalent']) }}</div>
                                @else
                                    <div class="small text-warning-emphasis">Sin tipo de cambio</div>
                                @endif
                            @endunless
                        </div>
                    </div>
                    @if($c['rate'])
                        <div class="small {{ $c['rate']['today'] ? 'text-muted' : 'text-warning-emphasis' }} mb-2">
                            <i class="bi bi-arrow-left-right"></i> {{ $c['rate']['label'] }}
                            @unless($c['rate']['today']) · del {{ \Illuminate\Support\Carbon::parse($c['rate']['date'])->format('d/m/Y') }} (no hay de hoy) @endunless
                        </div>
                    @endif

                    @forelse($c['places'] as $p)
                        <div class="d-flex justify-content-between align-items-center py-1 border-top">
                            <div>
                                <i class="bi {{ $p['kind'] === 'caja' ? 'bi-cash-stack' : 'bi-bank' }} text-muted me-1"></i>
                                <span>{{ $p['name'] }}</span>
                                <div class="small text-muted ms-4">{{ $p['detail'] }}</div>
                            </div>
                            <span class="fw-semibold {{ $p['amount'] < 0 ? 'text-danger' : '' }}">{{ $amt($c['symbol'], $p['amount']) }}</span>
                        </div>
                    @empty
                        <p class="text-muted small mb-0 border-top pt-2">No hay dinero guardado en esta moneda.</p>
                    @endforelse

                    <div class="d-flex justify-content-between small mt-2 pt-2 border-top">
                        <span class="text-success"><i class="bi bi-arrow-up-circle"></i> Entró {{ $amt($c['symbol'], $c['in']) }}</span>
                        <span class="text-danger"><i class="bi bi-arrow-down-circle"></i> Salió {{ $amt($c['symbol'], $c['out']) }}</span>
                    </div>
                    <div class="small text-muted text-end">en el período</div>
                </div>
            </div>
        </div>
    @endforeach
</div>

<p class="small text-muted mt-3"><i class="bi bi-info-circle"></i> {{ $finance['note'] }}</p>

@push('styles')
<style>
    .cur-hero { border-left: 4px solid #A85585 !important; }
    .cur-chip { background: #faf5f8; border: 1px solid #ecd7e3; border-radius: 999px; padding: .25rem .7rem; font-size: .85rem; }
    .cur-code { background: #A85585; font-size: .8rem; }
    .cur-card.is-base .cur-code { background: #6b7280; }
</style>
@endpush
