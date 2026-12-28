@extends('layouts.app')

@section('title', 'Lotes de gift cards')

@section('page')
@php
    $user = auth()->user();
    $co = $user->getCurrentCompany();
    $canCreate = $user->is_super_admin || ($co && $user->hasPermissionInCompany('gift-cards.create', $co));
@endphp
<div class="container-fluid">
    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
        <div>
            <h1 class="mb-1"><i class="bi bi-printer"></i> Lotes para imprimir</h1>
            <p class="text-muted mb-0">Tarjetas impresas por adelantado. Nacen sin activar: no sirven para pagar ni mueven dinero hasta que las vendes o las regalas.</p>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            <a href="{{ route('gift-cards.index') }}" class="btn btn-outline-secondary"><i class="bi bi-arrow-left"></i> Gift cards</a>
            @if($canCreate)<a href="{{ route('gift-cards.batches.create') }}" class="btn btn-primary"><i class="bi bi-plus-lg"></i> Crear lote</a>@endif
        </div>
    </div>

    @if(session('success'))
        <div class="alert alert-success d-flex justify-content-between align-items-center flex-wrap gap-2">
            <span><i class="bi bi-check-circle"></i> {{ session('success') }}</span>
            @if(session('print_batch'))<a href="{{ route('gift-cards.batches.print', session('print_batch')) }}" target="_blank" class="btn btn-sm btn-success"><i class="bi bi-printer"></i> Imprimir ahora</a>@endif
        </div>
    @endif
    @if($errors->any())<div class="alert alert-danger"><ul class="mb-0 ps-3">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif

    <div class="card border-0 shadow-sm mb-3">
        <div class="card-body small text-muted d-flex gap-4 flex-wrap">
            <span><strong class="text-body">1.</strong> Crea el lote: cantidad, monto y vigencia.</span>
            <span><strong class="text-body">2.</strong> Imprime la hoja (10 tarjetas por A4) y recórtalas.</span>
            <span><strong class="text-body">3.</strong> Al venderla, busca su código en Gift cards (o escanea el QR) y toca «Activar».</span>
        </div>
    </div>

    <div class="card border-0 shadow-sm">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light"><tr>
                    <th class="ps-3">Lote</th><th class="text-end">Monto</th><th>Vigencia</th>
                    <th class="text-center">Sin activar</th><th class="text-center">Vendidas</th><th class="text-center">Cortesía</th><th class="text-center">Anuladas</th><th></th>
                </tr></thead>
                <tbody>
                    @forelse($batches as $b)
                        <tr>
                            <td class="ps-3">
                                <a href="{{ route('gift-cards.index', ['batch' => $b->id]) }}" class="fw-semibold text-decoration-none">{{ $b->name }}</a>
                                <div class="small text-muted">{{ $b->quantity }} tarjetas · {{ $b->created_at->format('d/m/Y') }}{{ $b->creator ? ' · ' . $b->creator->name : '' }}</div>
                            </td>
                            <td class="text-end">{{ $setting->money($b->amount) }}</td>
                            <td class="small">{{ $b->expiry_months ? $b->expiry_months . ' meses desde la venta' : 'No vence' }}</td>
                            <td class="text-center"><span class="badge {{ $b->pending_count ? 'bg-info text-dark' : 'bg-light text-muted' }}">{{ $b->pending_count }}</span></td>
                            <td class="text-center"><span class="badge {{ $b->sold_count ? 'bg-success' : 'bg-light text-muted' }}">{{ $b->sold_count }}</span></td>
                            <td class="text-center"><span class="badge {{ $b->courtesy_count ? 'bg-primary' : 'bg-light text-muted' }}">{{ $b->courtesy_count }}</span></td>
                            <td class="text-center"><span class="badge {{ $b->voided_count ? 'bg-danger' : 'bg-light text-muted' }}">{{ $b->voided_count }}</span></td>
                            <td class="text-end text-nowrap">
                                <div class="btn-group">
                                    <a href="{{ route('gift-cards.batches.print', $b) }}" target="_blank" class="btn btn-sm btn-outline-primary" title="Imprimir las que faltan vender"><i class="bi bi-printer"></i> Imprimir</a>
                                    <button type="button" class="btn btn-sm btn-outline-primary dropdown-toggle dropdown-toggle-split" data-bs-toggle="dropdown" aria-expanded="false"><span class="visually-hidden">Más</span></button>
                                    <ul class="dropdown-menu dropdown-menu-end">
                                        <li><a class="dropdown-item" href="{{ route('gift-cards.batches.print', [$b, 'only' => 'all']) }}" target="_blank"><i class="bi bi-printer"></i> Imprimir todas (también las activadas)</a></li>
                                        <li><a class="dropdown-item" href="{{ route('gift-cards.index', ['batch' => $b->id]) }}"><i class="bi bi-list-ul"></i> Ver sus tarjetas</a></li>
                                        @if($canVoid && $b->pending_count)
                                            <li><hr class="dropdown-divider"></li>
                                            <li><button type="button" class="dropdown-item text-danger" data-bs-toggle="modal" data-bs-target="#gb-void" data-action="{{ route('gift-cards.batches.void-pending', $b) }}" data-name="{{ $b->name }}" data-count="{{ $b->pending_count }}"><i class="bi bi-x-circle"></i> Anular las sin activar</button></li>
                                        @endif
                                    </ul>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="text-center text-muted py-4">Todavía no hay lotes. Crea uno con «Crear lote» para imprimir tarjetas y tenerlas listas para vender.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
    <div class="mt-3">{{ $batches->links() }}</div>
</div>

@if($canVoid)
<div class="modal fade" id="gb-void" tabindex="-1" aria-labelledby="gb-void-title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content" method="POST" action="#">
            @csrf
            <div class="modal-header">
                <h5 class="modal-title" id="gb-void-title"><i class="bi bi-x-circle"></i> Anular tarjetas sin activar</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <p class="mb-2">Se anulan las <strong data-count></strong> tarjetas del lote <strong data-name></strong> que no se vendieron ni regalaron: sus códigos dejan de servir. Las activadas no cambian. No mueve dinero.</p>
                <label class="form-label" for="gb-reason">Motivo <span class="text-danger">*</span></label>
                <input type="text" name="reason" id="gb-reason" class="form-control no-uppercase" maxlength="255" required placeholder="Por ejemplo: se perdieron o se dañaron">
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                <button class="btn btn-danger"><i class="bi bi-x-circle"></i> Anular</button>
            </div>
        </form>
    </div>
</div>
<script>
document.getElementById('gb-void').addEventListener('show.bs.modal', function (e) {
    const btn = e.relatedTarget;
    this.querySelector('form').action = btn.dataset.action;
    this.querySelector('[data-name]').textContent = '«' + btn.dataset.name + '»';
    this.querySelector('[data-count]').textContent = btn.dataset.count;
});
</script>
@endif
@endsection
