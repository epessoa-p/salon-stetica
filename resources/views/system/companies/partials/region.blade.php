{{--
    País, zona horaria y moneda de la empresa (crear y editar empresa, solo super admin).
    Variables: $countries, $timezones, $currencies, $country, $timezone, $currency, $symbol.
    En edición, además: $editing = true, $salesCount (ventas registradas), $openCash (cajas abiertas)
    y $clock (hora actual del salón). Con $editing, cada cambio delicado muestra su advertencia.
--}}
@php
    $extraSelected = array_map('strtoupper', (array) ($extraCurrencies ?? []));
    $extraLocked = array_map('strtoupper', (array) ($extraInUse ?? []));
    $editing = $editing ?? false;
    $salesCount = $salesCount ?? 0;
    $openCash = $openCash ?? 0;
@endphp
<div class="row g-3 mb-3">
    <div class="col-md-5">
        <label for="country" class="form-label">País</label>
        <select data-search id="country" name="country" class="form-select @error('country') is-invalid @enderror" @if($editing) data-initial="{{ $initial['country'] ?? $country }}" data-label="País" @endif>
            @foreach($countries as $code => $info)
                <option value="{{ $code }}" data-currency="{{ $info[1] }}" data-tz="{{ $info[2] }}" @selected($country === $code)>{{ $info[0] }}</option>
            @endforeach
            <option value="" @selected(!$country)>Otro país</option>
        </select>
        <small class="text-muted">Propone la moneda y la zona horaria.</small>
        @error('country')<div class="invalid-feedback">{{ $message }}</div>@enderror
        @if($editing)
            <div class="alert alert-warning small py-2 px-3 mt-2 mb-0" data-warn-for="country" hidden>
                <i class="bi bi-exclamation-triangle-fill"></i>
                Al cambiar el país también cambian la <strong>moneda</strong> y la <strong>zona horaria</strong> propuestas. Revisa ambas antes de guardar.
            </div>
        @endif
    </div>
    <div class="col-md-7">
        <label for="timezone" class="form-label">Zona horaria <span class="text-danger">*</span></label>
        <select data-search id="timezone" name="timezone" class="form-select @error('timezone') is-invalid @enderror" required @if($editing) data-initial="{{ $initial['timezone'] ?? $timezone }}" data-label="Zona horaria" @endif>
            @foreach($timezones as $id => $label)
                <option value="{{ $id }}" @selected($timezone === $id)>{{ $label }}</option>
            @endforeach
        </select>
        <small class="text-muted">
            El sistema usa la hora del salón: "hoy", la agenda, la caja, la asistencia y los reportes.
            @isset($clock) Hora actual del salón: <strong>{{ $clock }}</strong>.@endisset
        </small>
        @error('timezone')<div class="invalid-feedback">{{ $message }}</div>@enderror
        @if($editing)
            <div class="alert alert-danger small py-2 px-3 mt-2 mb-0" data-warn-for="timezone" hidden>
                <i class="bi bi-exclamation-octagon-fill"></i>
                <strong>Cambia la hora del salón desde ya.</strong> Las citas, ventas y marcas ya registradas conservan su hora,
                pero cambia qué es «hoy», los recordatorios, los reportes del día y la tolerancia de asistencia.
                @if($openCash > 0)
                    <br>Hay {{ $openCash }} {{ $openCash === 1 ? 'caja abierta' : 'cajas abiertas' }}: conviene cerrarlas antes de cambiar la zona horaria.
                @endif
                Hazlo solo si la zona actual está mal.
            </div>
        @endif
    </div>
</div>
<div class="row g-3 mb-3">
    <div class="col-md-8">
        <label for="currency" class="form-label">Moneda <span class="text-danger">*</span></label>
        <select id="currency" name="currency" class="form-select @error('currency') is-invalid @enderror" required @if($editing) data-initial="{{ $initial['currency'] ?? $currency }}" data-label="Moneda" @endif>
            @foreach($currencies as $code => $info)
                <option value="{{ $code }}" data-symbol="{{ $info[1] }}" @selected($currency === $code)>{{ $code }} — {{ $info[0] }}</option>
            @endforeach
        </select>
        <small class="text-muted">Con ella se muestran precios y ventas, y define los billetes y monedas del cierre de caja.</small>
        @error('currency')<div class="invalid-feedback">{{ $message }}</div>@enderror
        @if($editing)
            <div class="alert alert-danger small py-2 px-3 mt-2 mb-0" data-warn-for="currency" hidden>
                <i class="bi bi-exclamation-octagon-fill"></i>
                @if($salesCount > 0)
                    <strong>La empresa ya tiene {{ number_format($salesCount) }} {{ $salesCount === 1 ? 'venta registrada' : 'ventas registradas' }}.</strong>
                    Cambiar la moneda <strong>no convierte</strong> los montos: lo ya vendido, la caja, las cuentas y los reportes se mostrarán con la moneda nueva.
                    Los precios de servicios y productos tampoco cambian solos.
                @else
                    Los precios de servicios y productos no se convierten: revísalos después de cambiar la moneda.
                @endif
                Los billetes y monedas del cierre de caja pasan a los de la moneda nueva, salvo que el salón tenga una lista propia.
            </div>
        @endif
    </div>
    <div class="col-md-4">
        <label for="currency_symbol" class="form-label">Símbolo</label>
        <input type="text" id="currency_symbol" name="currency_symbol" maxlength="10" class="form-control no-uppercase @error('currency_symbol') is-invalid @enderror"
               value="{{ $symbol }}">
        @error('currency_symbol')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>
</div>
{{-- Monedas en que el salón también cobra (además de la base). --}}
<div class="mb-3">
    <label class="form-label mb-1">Monedas que también acepta</label>
    <small class="text-muted d-block mb-2">
        Para salones que cobran en varias monedas (por ejemplo, Bs, dólares y USDT). Los precios, reportes y comisiones siguen en la moneda base;
        el salón carga cada día el tipo de cambio y arma sus formas de pago en esas monedas. Déjalas sin marcar si solo cobra en la moneda base.
    </small>
    <div class="d-flex flex-wrap gap-2" id="extra-currencies">
        @foreach(\App\Models\CompanySetting::allCurrencies() as $code => $info)
            @php $locked = in_array($code, $extraLocked, true); @endphp
            <label class="btn btn-sm btn-outline-secondary extra-cur" data-code="{{ $code }}" @if($locked) title="La usan formas de pago o cuentas: no se puede quitar" @endif>
                <input type="checkbox" class="form-check-input me-1" name="extra_currencies[]" value="{{ $code }}"
                       @checked(in_array($code, $extraSelected, true)) @if($locked) data-locked="1" @endif>
                {{ $code }} <span class="text-muted">· {{ $info[0] }}</span> @if($locked)<i class="bi bi-lock-fill"></i>@endif
            </label>
        @endforeach
    </div>
    @error('extra_currencies')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
</div>
<script>
    (function () {
        var country = document.getElementById('country');
        var currency = document.getElementById('currency');
        var symbol = document.getElementById('currency_symbol');
        var timezone = document.getElementById('timezone');

        // En edición: muestra la advertencia de cada campo delicado que cambió.
        function warn() {
            [country, timezone, currency].forEach(function (el) {
                var box = document.querySelector('[data-warn-for="' + el.id + '"]');
                if (box) box.hidden = !el.hasAttribute('data-initial') || el.value === el.getAttribute('data-initial');
            });
        }
        function currencyChanged() {
            var s = currency.options[currency.selectedIndex].getAttribute('data-symbol');
            if (s) symbol.value = s;
            warn();
        }
        currency.addEventListener('change', currencyChanged);
        timezone.addEventListener('change', warn);
        country.addEventListener('change', function () {
            var opt = this.options[this.selectedIndex];
            var c = opt.getAttribute('data-currency'), tz = opt.getAttribute('data-tz');
            if (c && currency.value !== c) { currency.value = c; currencyChanged(); }
            if (tz) timezone.value = tz;
            warn();
        });
        // La moneda base no se ofrece como adicional; las que están en uso no se pueden quitar.
        function syncExtras() {
            document.querySelectorAll('#extra-currencies .extra-cur').forEach(function (label) {
                var box = label.querySelector('input');
                var isBase = label.getAttribute('data-code') === currency.value;
                label.hidden = isBase;
                if (isBase) box.checked = false;
            });
        }
        document.querySelectorAll('#extra-currencies input[data-locked]').forEach(function (box) {
            box.addEventListener('click', function (e) { if (box.checked) return; e.preventDefault(); });
        });
        currency.addEventListener('change', syncExtras);
        syncExtras();
        warn();
    })();
</script>
