@csrf
@if($method->exists) @method('PUT') @endif

<div class="row g-3">
    @if(auth()->user()->is_super_admin && !$method->exists)
        <div class="col-md-6">
            <label class="form-label">Empresa <span class="text-danger">*</span></label>
            <select data-search name="company_id" class="form-select" required>
                <option value="">Seleccionar...</option>
                @foreach($companies as $c)
                    <option value="{{ $c->id }}" @selected(old('company_id') == $c->id)>{{ $c->name }}</option>
                @endforeach
            </select>
        </div>
    @endif

    <div class="col-md-6">
        <label class="form-label">Nombre <span class="text-danger">*</span></label>
        <input type="text" name="name" class="form-control" required maxlength="80"
               value="{{ old('name', $method->name) }}" placeholder="Ej. TARJETA DE DÉBITO">
    </div>

    <div class="col-md-6">
        <label class="form-label">Código</label>
        <input type="text" name="code" class="form-control no-uppercase" maxlength="40"
               value="{{ old('code', $method->code) }}" placeholder="Se genera del nombre" @disabled($method->exists)>
        @if($method->exists)<input type="hidden" name="code" value="{{ $method->code }}">@endif
        <small class="text-muted">Identificador interno con el que se guardan las ventas. Si lo dejas vacío se genera del nombre.</small>
    </div>

    <div class="col-md-6">
        <label class="form-label">Icono</label>
        <select name="icon" class="form-select">
            <option value="">Sin icono</option>
            @foreach($icons as $value => $label)
                <option value="{{ $value }}" @selected(old('icon', $method->icon) === $value)>{{ $label }}</option>
            @endforeach
        </select>
    </div>

    {{-- Moneda: solo si el salón cobra en más de una. --}}
    @php
        $methodCurrency = old('currency', $method->currency ?: $baseCurrency);
        $showCurrency = count($currencies) > 1 || $method->currency;
    @endphp
    @if($showCurrency)
        <div class="col-md-6">
            <label class="form-label" for="pm-currency">Moneda</label>
            <select name="currency" id="pm-currency" class="form-select @error('currency') is-invalid @enderror" @disabled($currencyLocked || $method->isSystem())>
                @foreach($currencies as $code => $name)
                    <option value="{{ $code }}" @selected($methodCurrency === $code)>{{ $code }} — {{ $name }}{{ $code === $baseCurrency ? ' (base)' : '' }}</option>
                @endforeach
            </select>
            @if($currencyLocked || $method->isSystem())<input type="hidden" name="currency" value="{{ $method->currency ?: $baseCurrency }}">@endif
            <small class="text-muted">
                @if($method->isSystem())
                    El Efectivo es de la moneda base. Para otra moneda crea, por ejemplo, «Efectivo USD».
                @elseif($currencyLocked)
                    Ya tiene cobros registrados: la moneda queda fija. Para otra moneda crea otra forma de pago.
                @else
                    Los montos con esta forma se cobran en esa moneda, al tipo de cambio del día. Ej.: «Efectivo USD», «USDT Binance».
                @endif
            </small>
            @error('currency')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>
    @else
        <input type="hidden" name="currency" value="{{ $baseCurrency }}">
    @endif

    <div class="col-md-3">
        <label class="form-label">Orden</label>
        <input type="number" name="sort_order" class="form-control no-uppercase" min="0" max="999"
               value="{{ old('sort_order', $method->sort_order ?? 0) }}">
        <small class="text-muted">Menor número aparece primero.</small>
    </div>

    <div class="col-md-3 d-flex align-items-end">
        <div class="form-check form-switch">
            <input type="hidden" name="active" value="0"><input class="form-check-input" type="checkbox" name="active" value="1" id="pm-active"
                   @checked(old('active', $method->active ?? true) || $method->isSystem()) @disabled($method->isSystem())>
            @if($method->isSystem())<input type="hidden" name="active" value="1">@endif
            <label class="form-check-label" for="pm-active">Activo</label>
        </div>
    </div>

    <div class="col-md-6">
        <div class="form-check form-switch">
            <input class="form-check-input" type="checkbox" name="affects_cash" value="1" id="pm-cash"
                   @checked(old('affects_cash', $method->affects_cash ?? false) || $method->isSystem()) @disabled($method->isSystem())>
            @if($method->isSystem())<input type="hidden" name="affects_cash" value="1">@endif
            <label class="form-check-label" for="pm-cash">Cuenta como efectivo</label>
        </div>
        <small class="text-muted">{{ $method->isSystem() ? 'El efectivo está siempre habilitado y siempre se cuenta.' : 'Entra al conteo del cierre de caja.' }}</small>
    </div>

    @unless($method->isSystem())
    <div class="col-md-6" id="pm-account-box">
        <label class="form-label" for="pm-account">Cuenta destino</label>
        <select name="financial_account_id" id="pm-account" class="form-select @error('financial_account_id') is-invalid @enderror">
            <option value="">Ninguna: queda solo en la caja</option>
            @foreach($accounts as $a)
                <option value="{{ $a->id }}" data-currency="{{ $a->currency ?: $baseCurrency }}" @selected((string) old('financial_account_id', $method->financial_account_id) === (string) $a->id)>{{ $a->name }}{{ $a->currency ? ' (' . $a->currency . ')' : '' }}</option>
            @endforeach
        </select>
        <small class="text-muted">Lo cobrado con esta forma se registra al momento en esa cuenta de Tesorería (p. ej. QR → BANCO).</small>
        @error('financial_account_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>
    <script>
        (function () {
            var cash = document.getElementById('pm-cash'), box = document.getElementById('pm-account-box'), sel = document.getElementById('pm-account');
            var cur = document.getElementById('pm-currency'), base = @json($baseCurrency);
            function sync() {
                box.style.display = cash.checked ? 'none' : '';
                if (cash.checked) sel.value = '';
                // Solo cuentas de la misma moneda que la forma de pago.
                var code = cur ? cur.value : base;
                Array.prototype.forEach.call(sel.options, function (o) {
                    if (!o.value) return;
                    var ok = o.getAttribute('data-currency') === code;
                    o.hidden = !ok; o.disabled = !ok;
                    if (!ok && o.selected) sel.value = '';
                });
            }
            cash.addEventListener('change', sync);
            if (cur) cur.addEventListener('change', sync);
            sync();
        })();
    </script>
    @endunless

    <div class="col-md-6">
        <div class="form-check form-switch">
            <input class="form-check-input" type="checkbox" name="is_default" value="1" id="pm-default"
                   @checked(old('is_default', $method->is_default ?? false))>
            <label class="form-check-label" for="pm-default">Predeterminada en el punto de venta</label>
        </div>
        <small class="text-muted">Solo una forma puede ser la predeterminada.</small>
    </div>
</div>

<hr class="my-4">

<div class="d-flex justify-content-end gap-2">
    <a href="{{ route('payment-methods.index') }}" class="btn btn-outline-secondary">Cancelar</a>
    <button class="btn btn-primary"><i class="bi bi-check-lg"></i> {{ $method->exists ? 'Guardar cambios' : 'Crear método' }}</button>
</div>
