{{--
    Activar una tarjeta de lote (detalle de la gift card). Recibe $card, $setting,
    $methods, $defaultMethod, $sources y $canCourtesy (GiftCardController::show).
--}}
<form class="card border-0 shadow-sm mb-3 gc-activate" method="POST" action="{{ route('gift-cards.activate', $card) }}">
    @csrf
    <div class="card-header bg-white fw-semibold"><i class="bi bi-lightning-charge"></i> Activar tarjeta</div>
    <div class="card-body">
        <p class="small text-muted">Tarjeta impresa del lote <strong>{{ $card->batch?->name }}</strong>. Actívala cuando la vendas o la regales: recién ahí sirve para pagar.
            {{ $card->batch?->expiry_months ? 'Vale ' . $card->batch->expiry_months . ' meses desde hoy.' : 'No vence.' }}</p>

        @if($canCourtesy)
            @include('sales.gift_cards._kind', ['courtesyOld' => old('courtesy')])
        @endif

        <div class="row g-3">
            <div class="col-md-6 gc-pay">
                <label class="form-label" for="ga-method">Forma de pago <span class="text-danger">*</span></label>
                <select name="payment_method" id="ga-method" class="form-select" required>
                    @foreach($methods as $code => $label)
                        <option value="{{ $code }}" @selected(old('payment_method', $defaultMethod) === $code)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-12 gc-pay">
                @include('finance.partials.payment_source', ['sources' => $sources, 'label' => 'Entra a', 'selectedAccount' => null])
            </div>
        </div>

        <details class="mt-2" @if(old('recipient_name') || old('sender_name') || old('recipient_phone')) open @endif>
            <summary class="small fw-semibold text-primary" style="cursor: pointer;">Cargar Para y De en el sistema <span class="text-muted fw-normal">(opcional: también se pueden escribir a mano en la tarjeta)</span></summary>
            <div class="row g-3 mt-1">
                <div class="col-md-6">
                    <label class="form-label" for="ga-to">Para</label>
                    <input type="text" name="recipient_name" id="ga-to" class="form-control no-uppercase" maxlength="150" value="{{ old('recipient_name') }}">
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="ga-phone">Teléfono de quien la recibe</label>
                    <input type="text" name="recipient_phone" id="ga-phone" class="form-control no-uppercase" maxlength="30" value="{{ old('recipient_phone') }}" placeholder="Para enviarla por WhatsApp">
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="ga-from">De</label>
                    <input type="text" name="sender_name" id="ga-from" class="form-control no-uppercase" maxlength="150" value="{{ old('sender_name') }}">
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="ga-client">Cliente que la compra</label>
                    <select name="client_id" id="ga-client" class="form-select" data-search data-search-url="{{ route('gift-cards.clients') }}">
                        <option value="">Buscar por nombre, teléfono o CI…</option>
                        @if(old('client_id') && ($old = \App\Models\Client::find(old('client_id'))))<option value="{{ $old->id }}" selected>{{ $old->full_name }}</option>@endif
                    </select>
                </div>
                <div class="col-12">
                    <label class="form-label" for="ga-message">Mensaje</label>
                    <input type="text" name="message" id="ga-message" class="form-control no-uppercase" maxlength="500" value="{{ old('message') }}">
                </div>
            </div>
        </details>

        <button class="btn btn-success btn-lg w-100 mt-3" type="submit"><i class="bi bi-check2-circle"></i> <span id="ga-submit">Cobrar {{ $setting->money($card->amount) }} y activar</span></button>
    </div>
</form>
<script>
(function () {
    const label = document.getElementById('ga-submit');
    const sale = @json('Cobrar ' . $setting->money($card->amount) . ' y activar');
    document.addEventListener('gc-kind', function () {
        const on = document.getElementById('gc-kind-courtesy')?.checked;
        label.textContent = on ? 'Activar como cortesía' : sale;
    });
})();
</script>
