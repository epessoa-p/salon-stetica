@extends('layouts.app')

@section('title', 'Gift cards')

@section('page')
@php
    $user = auth()->user();
    $co = $user->getCurrentCompany();
    $can = fn ($p) => $user->is_super_admin || ($co && $user->hasPermissionInCompany($p, $co));
@endphp
<div class="container-fluid">
    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
        <div>
            <h1 class="mb-1"><i class="bi bi-gift"></i> Gift cards</h1>
            <p class="text-muted mb-0">Tarjetas de regalo: se venden aquí y quien tenga el código paga con ellas en el punto de venta.</p>
        </div>
        @if(empty($noCompany) && $co)
            <div class="d-flex gap-2 flex-wrap">
                <a href="{{ route('gift-cards.batches.index') }}" class="btn btn-outline-primary"><i class="bi bi-printer"></i> Lotes para imprimir</a>
                @if($can('gift-cards.create'))<a href="{{ route('gift-cards.create') }}" class="btn btn-primary"><i class="bi bi-plus-lg"></i> Vender gift card</a>@endif
            </div>
        @endif
    </div>

    @if(!empty($noCompany))
        <div class="alert alert-info"><i class="bi bi-info-circle-fill"></i> Las gift cards se venden dentro de una empresa.</div>
    @else
        @if(session('success'))<div class="alert alert-success"><i class="bi bi-check-circle"></i> {{ session('success') }}</div>@endif
        @if($batch)
            <div class="alert alert-info d-flex justify-content-between align-items-center flex-wrap gap-2">
                <span><i class="bi bi-collection"></i> Tarjetas del lote <strong>{{ $batch->name }}</strong> ({{ $batch->quantity }} de {{ $setting->money($batch->amount) }}).</span>
                <a href="{{ route('gift-cards.index') }}" class="btn btn-sm btn-outline-secondary">Ver todas</a>
            </div>
        @endif
        @if($totals)
            <div class="row g-3 mb-3">
                <div class="col-sm-6 col-lg-3">
                    <div class="card border-0 shadow-sm h-100"><div class="card-body">
                        <div class="small text-muted">Vendido (sin anuladas)</div>
                        <div class="fs-4 fw-bold">{{ $setting->money($totals['sold']) }}</div>
                    </div></div>
                </div>
                <div class="col-sm-6 col-lg-3">
                    <div class="card border-0 shadow-sm h-100"><div class="card-body">
                        <div class="small text-muted">Saldo por usar (vigentes)</div>
                        <div class="fs-4 fw-bold text-primary">{{ $setting->money($totals['outstanding']) }}</div>
                        <div class="small text-muted">Lo que los clientes todavía pueden usar{{ $totals['courtesy'] > 0 ? ', con las de cortesía' : '' }}.</div>
                    </div></div>
                </div>
                @if($totals['courtesy'] > 0)
                    <div class="col-sm-6 col-lg-3">
                        <div class="card border-0 shadow-sm h-100"><div class="card-body">
                            <div class="small text-muted">Regalado (cortesía)</div>
                            <div class="fs-4 fw-bold">{{ $setting->money($totals['courtesy']) }}</div>
                            <div class="small text-muted">No entró dinero: al usarlas cuenta como descuento.</div>
                        </div></div>
                    </div>
                @endif
                @if($totals['pending'] > 0)
                    <div class="col-sm-6 col-lg-3">
                        <div class="card border-0 shadow-sm h-100"><div class="card-body">
                            <div class="small text-muted">Impresas sin activar</div>
                            <div class="fs-4 fw-bold">{{ $totals['pending'] }}</div>
                            <a href="{{ route('gift-cards.index', ['status' => 'pending']) }}" class="small">Ver cuáles</a>
                        </div></div>
                    </div>
                @endif
            </div>
        @endif

        <form class="card border-0 shadow-sm mb-3" method="GET">
            <div class="card-body d-flex gap-2 flex-wrap align-items-end">
                <div class="flex-grow-1" style="min-width: 220px;">
                    <label class="form-label small mb-1" for="gc-q">Buscar</label>
                    <input type="search" name="q" id="gc-q" class="form-control" value="{{ $filters['q'] }}" placeholder="Código (o escanea el QR), para, de o teléfono">
                </div>
                <div>
                    <label class="form-label small mb-1" for="gc-status">Estado</label>
                    <select name="status" id="gc-status" class="form-select">
                        <option value="">Todos</option>
                        @foreach(\App\Models\GiftCard::STATES as $key => [$label])
                            <option value="{{ $key }}" @selected($filters['status'] === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <button class="btn btn-outline-primary"><i class="bi bi-search"></i> Filtrar</button>
                @if($batch)<input type="hidden" name="batch" value="{{ $batch->id }}">@endif
                @if($filters['q'] !== '' || $filters['status'] !== '')<a href="{{ route('gift-cards.index', array_filter(['batch' => $batch?->id])) }}" class="btn btn-link">Limpiar</a>@endif
            </div>
        </form>

        <div class="card border-0 shadow-sm">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light"><tr>
                        <th class="ps-3">Código</th>
                        @if($showCompany)<th>Empresa</th>@endif
                        <th>Para</th><th class="text-end">Monto</th><th class="text-end">Saldo</th><th>Vence</th><th>Estado</th><th></th>
                    </tr></thead>
                    <tbody>
                        @forelse($cards as $c)
                            <tr>
                                <td class="ps-3">
                                    <a href="{{ route('gift-cards.show', $c) }}" class="text-decoration-none"><code class="fs-6 fw-bold">{{ $c->code }}</code></a>
                                    <div class="small text-muted">{{ $c->created_at->format('d/m/Y') }}</div>
                                </td>
                                @if($showCompany)<td>{{ $c->company?->name }}</td>@endif
                                <td>{{ $c->recipient_name ?: '—' }}@if($c->sender_name)<div class="small text-muted">de {{ $c->sender_name }}</div>@endif</td>
                                <td class="text-end">{{ number_format($c->amount, 2) }}</td>
                                <td class="text-end fw-semibold">{{ number_format($c->balance(), 2) }}</td>
                                <td class="small">{{ $c->expires_on?->format('d/m/Y') ?? ($c->isPending() ? 'Al activarla' : 'No vence') }}</td>
                                <td><span class="badge {{ $c->statusBadge() }}">{{ $c->statusLabel() }}</span>@if($c->is_courtesy) <span class="badge bg-light text-dark border">Cortesía</span>@endif</td>
                                <td class="text-end"><a href="{{ route('gift-cards.show', $c) }}" class="btn btn-sm btn-outline-primary" title="Ver"><i class="bi bi-eye"></i></a></td>
                            </tr>
                        @empty
                            <tr><td colspan="{{ $showCompany ? 8 : 7 }}" class="text-center text-muted py-4">
                                @if($filters['q'] !== '' || $filters['status'] !== '')No hay gift cards con ese filtro.@else Todavía no hay gift cards. Vende la primera con «Vender gift card».@endif
                            </td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        <div class="mt-3">{{ $cards->links() }}</div>
    @endif
</div>
@endsection
