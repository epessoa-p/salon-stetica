@extends('layouts.app')

@section('title', 'Gift card ' . $card->code)

@section('page')
@php $balance = $card->balance(); $pending = $card->isPending() && !$card->voided_at; @endphp
<div class="container-fluid" style="max-width: 1040px;">
    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
        <div>
            <h1 class="mb-1"><i class="bi bi-gift"></i> Gift card <code class="fs-3">{{ $card->code }}</code></h1>
            @php $when = $card->activated_at ?? $card->created_at; $who = $card->activated_by ? \App\Models\User::find($card->activated_by) : $card->creator; @endphp
            <p class="text-muted mb-0">
                @if($card->isPending())
                    Impresa en el lote «{{ $card->batch?->name }}» el {{ $card->created_at->format('d/m/Y') }}. Todavía no se vendió.
                @else
                    {{ $card->is_courtesy ? 'Regalada' : 'Vendida' }} el {{ $when->format('d/m/Y H:i') }}{{ $who ? ' por ' . $who->name : '' }}.
                @endif
            </p>
        </div>
        <a href="{{ route('gift-cards.index') }}" class="btn btn-outline-secondary"><i class="bi bi-arrow-left"></i> Volver</a>
    </div>

    @if(session('success'))<div class="alert alert-success"><i class="bi bi-check-circle"></i> {{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger"><ul class="mb-0 ps-3">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif

    <div class="row g-4">
        <div class="col-lg-5">
            <div class="gc-card {{ !in_array($card->status(), ['active', 'pending'], true) ? 'is-off' : '' }}">
                <div class="gc-card-top">
                    <span class="gc-card-brand">
                        @if($company->logo && \Illuminate\Support\Facades\Storage::disk('public')->exists($company->logo))
                            <img src="{{ asset('storage/' . $company->logo) }}" alt="">
                        @endif
                        {{ $company->name }}
                    </span>
                    <span class="gc-card-tag"><i class="bi bi-gift"></i> Gift card</span>
                </div>
                <div class="gc-card-amount">{{ $setting->money($card->amount) }}</div>
                <div class="gc-card-names">
                    @if($card->recipient_name)<span>Para: {{ $card->recipient_name }}</span>@endif
                    @if($card->sender_name)<span>De: {{ $card->sender_name }}</span>@endif
                </div>
                @if($card->message)<div class="gc-card-msg">“{{ $card->message }}”</div>@endif
                <div class="gc-card-bottom">
                    <span class="gc-card-code">{{ $card->code }}</span>
                    <span>{{ $card->validityText() }}</span>
                </div>
            </div>

            <div class="d-flex gap-2 flex-wrap mt-3">
                <a href="{{ route('gift-cards.print', $card) }}" target="_blank" class="btn btn-primary"><i class="bi bi-printer"></i> Imprimir</a>
                @unless($pending)<a href="{{ $whatsapp }}" target="_blank" rel="noopener" class="btn btn-success"><i class="bi bi-whatsapp"></i> Enviar por WhatsApp</a>@endunless
                @if($share)
                    <button type="button" class="btn btn-outline-primary" id="gc-share"><i class="bi bi-share"></i> Compartir imagen</button>
                @endif
                @if($canVoid)
                    <button type="button" class="btn btn-outline-danger ms-auto" data-bs-toggle="modal" data-bs-target="#gc-void"><i class="bi bi-x-circle"></i> Anular</button>
                @endif
            </div>
            @if($share)<div class="small text-muted mt-1">El mensaje de WhatsApp lleva un enlace que muestra la tarjeta.</div>@endif
            @if(!$card->recipient_phone && !$pending)<div class="small text-muted mt-1">Sin teléfono: WhatsApp te deja elegir a quién mandarla.</div>@endif
            @if($share)<div class="small mt-1 d-none" id="gc-share-msg" role="status"></div>@endif
        </div>

        <div class="col-lg-7">
            @if($activation)
                @include('sales.gift_cards._activate', $activation)
            @elseif($pending)
                <div class="alert alert-info"><i class="bi bi-hourglass-split"></i> Esta tarjeta del lote <strong>{{ $card->batch?->name }}</strong> todavía no se activó: no sirve para pagar hasta que alguien con permiso la venda o la regale.</div>
            @endif
            <div class="card border-0 shadow-sm mb-3">
                <div class="card-body d-flex flex-wrap gap-4 align-items-center">
                    <div>
                        <div class="small text-muted">Saldo</div>
                        <div class="fs-2 fw-bold {{ $balance > 0 ? 'text-success' : 'text-muted' }}">{{ $setting->money($balance) }}</div>
                    </div>
                    <div>
                        <div class="small text-muted">Estado</div>
                        <span class="badge fs-6 {{ $card->statusBadge() }}">{{ $card->statusLabel() }}</span>
                    </div>
                    <div class="small">
                        <div><span class="text-muted">Monto:</span> {{ $setting->money($card->amount) }}</div>
                        @if($card->is_courtesy)
                            <div><span class="text-muted">Cortesía:</span> {{ $card->courtesy_reason ?: 'sin motivo' }}</div>
                        @elseif($card->payment_method)
                            <div><span class="text-muted">Cobrada con:</span> {{ \App\Models\PaymentMethod::label($card->payment_method, $card->company_id) }}</div>
                        @endif
                        @if($card->batch)<div><span class="text-muted">Lote:</span> <a href="{{ route('gift-cards.index', ['batch' => $card->batch_id]) }}">{{ $card->batch->name }}</a></div>@endif
                        @if($card->activated_at && $card->batch_id)<div><span class="text-muted">Activada:</span> {{ $card->activated_at->format('d/m/Y H:i') }}</div>@endif
                        @if($card->client)<div><span class="text-muted">Comprada por:</span> {{ $card->client->full_name }}</div>@endif
                        @if($card->recipient_phone)<div><span class="text-muted">Teléfono:</span> {{ $card->recipient_phone }}</div>@endif
                    </div>
                </div>
                @if($card->voided_at)
                    <div class="card-footer bg-danger-subtle small"><i class="bi bi-x-circle"></i> Anulada el {{ $card->voided_at->format('d/m/Y H:i') }}: {{ $card->void_reason }}</div>
                @endif
            </div>

            <div class="card border-0 shadow-sm">
                <div class="card-header bg-white fw-semibold"><i class="bi bi-clock-history"></i> Movimientos</div>
                <div class="table-responsive">
                    <table class="table align-middle mb-0">
                        <thead class="table-light"><tr><th class="ps-3">Fecha</th><th>Detalle</th><th class="text-end pe-3">Monto</th></tr></thead>
                        <tbody>
                            @if($card->movements->isEmpty())
                                <tr><td colspan="3" class="text-center text-muted py-3">Sin movimientos: el saldo se carga al activarla.</td></tr>
                            @endif
                            @foreach($card->movements as $m)
                                <tr>
                                    <td class="ps-3 small text-nowrap">{{ $m->created_at->format('d/m/Y H:i') }}</td>
                                    <td>
                                        <span class="badge {{ \App\Models\GiftCardMovement::TYPES[$m->type][1] ?? 'bg-secondary' }}">{{ \App\Models\GiftCardMovement::TYPES[$m->type][0] ?? $m->type }}</span>
                                        @if($m->sale)<a href="{{ route('sales.show', $m->sale) }}" class="ms-1">{{ $m->sale->sale_number }}</a>@endif
                                        <div class="small text-muted">{{ $m->notes }}{{ $m->creator ? ' · ' . $m->creator->name : '' }}</div>
                                    </td>
                                    <td class="text-end pe-3 fw-semibold {{ (float) $m->amount < 0 ? 'text-danger' : 'text-success' }}">{{ (float) $m->amount < 0 ? '−' : '+' }}{{ number_format(abs((float) $m->amount), 2) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

@if($canVoid)
<div class="modal fade" id="gc-void" tabindex="-1" aria-labelledby="gc-void-title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content" method="POST" action="{{ route('gift-cards.destroy', $card) }}">
            @csrf @method('DELETE')
            <div class="modal-header">
                <h5 class="modal-title" id="gc-void-title"><i class="bi bi-x-circle"></i> Anular {{ $card->code }}</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                @if($card->cash_movement_id)
                    <p class="mb-2">Se devuelve su cobro ({{ $setting->money($card->amount) }}): si la caja en que se cobró sigue abierta se anula el ingreso; si ya cerró, sale como egreso de una caja abierta. El código deja de servir.</p>
                @else
                    <p class="mb-2">{{ $pending ? 'No se vendió: no hay dinero que devolver.' : 'Es de cortesía: no hay dinero que devolver.' }} El código deja de servir.</p>
                @endif
                <label class="form-label" for="gc-reason">Motivo <span class="text-danger">*</span></label>
                <input type="text" name="reason" id="gc-reason" class="form-control" maxlength="255" required>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                <button class="btn btn-danger"><i class="bi bi-x-circle"></i> Anular</button>
            </div>
        </form>
    </div>
</div>
@endif

@include('sales.gift_cards._card_style')
@if($share)
    <script>window.GIFT_CARD_SHARE = @json($share);</script>
    <script src="{{ asset('js/gift-card-share.js') }}?v={{ filemtime(public_path('js/gift-card-share.js')) }}"></script>
@endif
@endsection
