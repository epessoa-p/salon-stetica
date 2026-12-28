@extends('layouts.app')

@section('title', 'Vender gift card')

@section('page')
<div class="container-fluid" style="max-width: 1040px;">
    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
        <div>
            <h1 class="mb-1"><i class="bi bi-gift"></i> Vender gift card</h1>
            <p class="text-muted mb-0">El cobro entra a la caja o a una cuenta. Quien tenga el código la usa para pagar.</p>
        </div>
        <a href="{{ route('gift-cards.index') }}" class="btn btn-outline-secondary"><i class="bi bi-arrow-left"></i> Volver</a>
    </div>

    @if($errors->any())<div class="alert alert-danger"><ul class="mb-0 ps-3">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif

    <form action="{{ route('gift-cards.store') }}" method="POST" id="gc-form">
        @csrf
        <div class="row g-4">
            <div class="col-lg-7">
                <div class="card border-0 shadow-sm">
                    <div class="card-body p-4">
                        @if($canCourtesy)
                            @include('sales.gift_cards._kind', ['courtesyOld' => old('courtesy')])
                        @endif
                        <label class="form-label fw-semibold" for="gc-amount">Monto <span class="text-danger">*</span></label>
                        @if(count($amounts))
                            <div class="d-flex flex-wrap gap-2 mb-2" id="gc-presets">
                                @foreach($amounts as $a)
                                    <button type="button" class="btn btn-outline-primary gc-preset" data-amount="{{ $a }}">{{ $setting->money($a) }}</button>
                                @endforeach
                            </div>
                        @endif
                        <div class="input-group input-group-lg mb-3" style="max-width: 260px;">
                            <span class="input-group-text">{{ $setting->currency_symbol }}</span>
                            <input type="number" name="amount" id="gc-amount" class="form-control text-end no-uppercase" min="1" step="{{ $setting->stepAttr() }}" value="{{ old('amount') }}" required placeholder="Otro monto">
                        </div>

                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label" for="gc-to">Para</label>
                                <input type="text" name="recipient_name" id="gc-to" class="form-control no-uppercase" maxlength="150" value="{{ old('recipient_name') }}" placeholder="Nombre de quien la recibe">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="gc-phone">Teléfono de quien la recibe</label>
                                <input type="text" name="recipient_phone" id="gc-phone" class="form-control no-uppercase" maxlength="30" value="{{ old('recipient_phone') }}" placeholder="Para enviarla por WhatsApp">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="gc-from">De</label>
                                <input type="text" name="sender_name" id="gc-from" class="form-control no-uppercase" maxlength="150" value="{{ old('sender_name') }}" placeholder="Quien la regala">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="gc-client">Cliente que la compra <span class="text-muted small">(opcional)</span></label>
                                <select name="client_id" id="gc-client" class="form-select" data-search data-search-url="{{ route('gift-cards.clients') }}">
                                    <option value="">Buscar por nombre, teléfono o CI…</option>
                                    @if(old('client_id') && ($old = \App\Models\Client::find(old('client_id'))))<option value="{{ $old->id }}" selected>{{ $old->full_name }}</option>@endif
                                </select>
                            </div>
                            <div class="col-12">
                                <label class="form-label" for="gc-message">Mensaje</label>
                                <textarea name="message" id="gc-message" rows="2" class="form-control no-uppercase" maxlength="500" placeholder="¡Feliz cumpleaños! Disfruta tu día de spa.">{{ old('message') }}</textarea>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="gc-expires">Válida hasta</label>
                                <input type="date" name="expires_on" id="gc-expires" class="form-control no-uppercase" min="{{ today()->toDateString() }}"
                                       value="{{ old('expires_on', $expiry?->toDateString()) }}">
                                <div class="form-check mt-1">
                                    <input class="form-check-input" type="checkbox" name="no_expiry" value="1" id="gc-no-expiry" @checked(old('no_expiry', $expiry ? null : 1))>
                                    <label class="form-check-label small" for="gc-no-expiry">No vence</label>
                                </div>
                            </div>
                            <div class="col-md-6 gc-pay">
                                <label class="form-label" for="gc-method">Forma de pago <span class="text-danger">*</span></label>
                                <select name="payment_method" id="gc-method" class="form-select" required>
                                    @foreach($methods as $code => $label)
                                        <option value="{{ $code }}" @selected(old('payment_method', $defaultMethod) === $code)>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-12 gc-pay">
                                @include('finance.partials.payment_source', ['sources' => $sources, 'label' => 'Entra a', 'selectedAccount' => null])
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-lg-5">
                <div class="position-sticky" style="top: 1rem;">
                    <div class="small text-muted mb-2">Así se verá</div>
                    <div class="gc-card">
                        <div class="gc-card-top">
                            <span class="gc-card-brand">{{ auth()->user()->getCurrentCompany()?->name }}</span>
                            <span class="gc-card-tag"><i class="bi bi-gift"></i> Gift card</span>
                        </div>
                        <div class="gc-card-amount" id="pv-amount">{{ $setting->currency_symbol }} 0.00</div>
                        <div class="gc-card-names"><span id="pv-to"></span><span id="pv-from"></span></div>
                        <div class="gc-card-msg" id="pv-msg"></div>
                        <div class="gc-card-bottom">
                            <span class="gc-card-code">GC-••••-••••</span>
                            <span id="pv-exp"></span>
                        </div>
                    </div>
                    <p class="small text-muted mt-2 mb-3">El código se genera al guardar. Luego podrás imprimirla o enviarla por WhatsApp.</p>
                    <button class="btn btn-success btn-lg w-100" type="submit"><i class="bi bi-check2-circle"></i> <span id="gc-submit">Cobrar y emitir</span></button>
                </div>
            </div>
        </div>
    </form>
</div>

@include('sales.gift_cards._card_style')
<style>.gc-preset.active { background: #A85585; border-color: #A85585; color: #fff; }</style>
<script>
(function () {
    const $ = (id) => document.getElementById(id);
    const symbol = @json($setting->currency_symbol);
    const fmt = (n) => symbol + ' ' + (Number(n) || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const amount = $('gc-amount'), noExp = $('gc-no-expiry'), exp = $('gc-expires');

    function render() {
        $('pv-amount').textContent = fmt(amount.value);
        const courtesy = !!document.querySelector('[name=courtesy][value="1"]:checked');
        $('gc-submit').textContent = courtesy ? 'Emitir como cortesía' : (Number(amount.value) > 0 ? 'Cobrar ' + fmt(amount.value) + ' y emitir' : 'Cobrar y emitir');
        $('pv-to').textContent = $('gc-to').value ? 'Para: ' + $('gc-to').value : '';
        $('pv-from').textContent = $('gc-from').value ? 'De: ' + $('gc-from').value : '';
        $('pv-msg').textContent = $('gc-message').value ? '“' + $('gc-message').value + '”' : '';
        exp.disabled = noExp.checked;
        const d = exp.value ? exp.value.split('-').reverse().join('/') : '';
        $('pv-exp').textContent = noExp.checked ? 'Sin vencimiento' : (d ? 'Válida hasta ' + d : '');
        document.querySelectorAll('.gc-preset').forEach((b) => b.classList.toggle('active', Number(b.dataset.amount) === Number(amount.value)));
    }
    document.querySelectorAll('.gc-preset').forEach((b) => b.addEventListener('click', () => { amount.value = b.dataset.amount; render(); }));
    ['gc-amount', 'gc-to', 'gc-from', 'gc-message', 'gc-expires'].forEach((id) => $(id).addEventListener('input', render));
    noExp.addEventListener('change', render);
    document.addEventListener('gc-kind', render);
    // Al elegir el cliente que compra, su nombre queda como «De» si está vacío.
    $('gc-client').addEventListener('change', (e) => {
        const opt = e.target.selectedOptions[0];
        if (opt && opt.value && !$('gc-from').value) { $('gc-from').value = opt.textContent.trim(); render(); }
    });
    render();
})();
</script>
@endsection
