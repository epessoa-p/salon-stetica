@extends('layouts.app')

@section('title', 'Crear lote de gift cards')

@section('page')
<div class="container-fluid" style="max-width: 820px;">
    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
        <div>
            <h1 class="mb-1"><i class="bi bi-printer"></i> Crear lote</h1>
            <p class="text-muted mb-0">Genera tarjetas con su código y QR, listas para imprimir. No mueven dinero hasta que las actives al venderlas o regalarlas.</p>
        </div>
        <a href="{{ route('gift-cards.batches.index') }}" class="btn btn-outline-secondary"><i class="bi bi-arrow-left"></i> Volver</a>
    </div>

    @if($errors->any())<div class="alert alert-danger"><ul class="mb-0 ps-3">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif

    <form action="{{ route('gift-cards.batches.store') }}" method="POST" class="card border-0 shadow-sm">
        @csrf
        <div class="card-body p-4">
            <div class="row g-3">
                <div class="col-md-8">
                    <label class="form-label" for="gb-name">Nombre del lote <span class="text-danger">*</span></label>
                    <input type="text" name="name" id="gb-name" class="form-control no-uppercase" maxlength="100" required value="{{ old('name', 'Gift cards ' . today()->format('d/m/Y')) }}" placeholder="Por ejemplo: Navidad 2026">
                    <div class="form-text">Para reconocerlo después. No se imprime.</div>
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="gb-qty">Cantidad <span class="text-danger">*</span></label>
                    <input type="number" name="quantity" id="gb-qty" class="form-control no-uppercase" min="1" max="{{ \App\Models\GiftCardBatch::MAX_QUANTITY }}" step="1" required value="{{ old('quantity', 20) }}">
                    <div class="form-text" id="gb-sheets"></div>
                </div>

                <div class="col-12">
                    <label class="form-label fw-semibold" for="gb-amount">Monto de cada tarjeta <span class="text-danger">*</span></label>
                    @if(count($amounts))
                        <div class="d-flex flex-wrap gap-2 mb-2">
                            @foreach($amounts as $a)
                                <button type="button" class="btn btn-outline-primary gb-preset" data-amount="{{ $a }}">{{ $setting->money($a) }}</button>
                            @endforeach
                        </div>
                    @endif
                    <div class="input-group" style="max-width: 240px;">
                        <span class="input-group-text">{{ $setting->currency_symbol }}</span>
                        <input type="number" name="amount" id="gb-amount" class="form-control text-end no-uppercase" min="1" step="{{ $setting->stepAttr() }}" required value="{{ old('amount') }}" placeholder="Otro monto">
                    </div>
                    <div class="form-text">Se imprime en la tarjeta. Para otro monto, crea otro lote.</div>
                </div>

                <div class="col-md-6">
                    <label class="form-label" for="gb-months">Vigencia desde que se vende</label>
                    <div class="input-group">
                        <input type="number" name="expiry_months" id="gb-months" class="form-control no-uppercase" min="1" max="120" step="1" value="{{ old('expiry_months', $months ?: 12) }}">
                        <span class="input-group-text">meses</span>
                    </div>
                    <div class="form-check mt-1">
                        <input class="form-check-input" type="checkbox" name="no_expiry" value="1" id="gb-no-expiry" @checked(old('no_expiry', $months ? null : 1))>
                        <label class="form-check-label small" for="gb-no-expiry">No vence</label>
                    </div>
                </div>
                <div class="col-md-6 small text-muted d-flex align-items-center">
                    <div><i class="bi bi-info-circle"></i> La fecha de vencimiento se calcula el día que se activa cada tarjeta. En la tarjeta se imprime, por ejemplo, «Válida 12 meses desde su compra».</div>
                </div>
            </div>
        </div>
        <div class="card-footer bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
            <span class="small text-muted" id="gb-total"></span>
            <button class="btn btn-primary btn-lg" type="submit"><i class="bi bi-collection"></i> Crear lote</button>
        </div>
    </form>
</div>
<style>.gb-preset.active { background: #A85585; border-color: #A85585; color: #fff; }</style>
<script>
(function () {
    const $ = (id) => document.getElementById(id);
    const symbol = @json($setting->currency_symbol);
    const qty = $('gb-qty'), amount = $('gb-amount'), months = $('gb-months'), noExp = $('gb-no-expiry');
    const fmt = (n) => symbol + ' ' + (Number(n) || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    function render() {
        const n = Math.max(0, parseInt(qty.value, 10) || 0);
        const sheets = Math.ceil(n / 10);
        $('gb-sheets').textContent = n ? sheets + (sheets === 1 ? ' hoja A4' : ' hojas A4') + ' (10 por hoja)' : '';
        $('gb-total').textContent = n && Number(amount.value) > 0 ? n + ' tarjetas de ' + fmt(amount.value) + ' · ' + fmt(n * amount.value) + ' si se venden todas' : '';
        months.disabled = noExp.checked;
        document.querySelectorAll('.gb-preset').forEach((b) => b.classList.toggle('active', Number(b.dataset.amount) === Number(amount.value)));
    }
    document.querySelectorAll('.gb-preset').forEach((b) => b.addEventListener('click', () => { amount.value = b.dataset.amount; render(); }));
    [qty, amount].forEach((el) => el.addEventListener('input', render));
    noExp.addEventListener('change', render);
    render();
})();
</script>
@endsection
