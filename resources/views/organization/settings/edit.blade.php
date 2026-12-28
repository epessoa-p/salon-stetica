@extends('layouts.app')

@section('title', 'Preferencias')

@section('page')
<div class="container-fluid" style="max-width: 1000px;">
    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
        <div>
            <h1 class="mb-1"><i class="bi bi-sliders"></i> Preferencias</h1>
            <p class="text-muted mb-0">Moneda, impuestos, datos de facturación y formato de folios{{ $company ? ' de ' . $company->name : '' }}.</p>
        </div>
    </div>

    @if($errors->any())
        <div class="alert alert-danger"><ul class="mb-0 ps-3">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
    @endif

    @if(auth()->user()->is_super_admin)
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-body p-3">
                <form method="GET" action="{{ route('settings.edit') }}" class="row g-2 align-items-end">
                    <div class="col-md-8">
                        <label class="form-label small mb-1">Empresa a configurar</label>
                        <select data-search name="company_id" class="form-select" onchange="this.form.submit()">
                            <option value="">Seleccionar empresa...</option>
                            @foreach($companies as $c)
                                <option value="{{ $c->id }}" @selected($company && $company->id === $c->id)>{{ $c->name }}</option>
                            @endforeach
                        </select>
                    </div>
                </form>
            </div>
        </div>
    @endif

    @if(!$company)
        <div class="alert alert-info d-flex align-items-center gap-2">
            <i class="bi bi-info-circle-fill"></i> Selecciona una empresa para ver y editar sus preferencias.
        </div>
    @else
    <form action="{{ route('settings.update') }}" method="POST">
        @csrf @method('PUT')
        <input type="hidden" name="company_id" value="{{ $company->id }}">

        <div class="row g-4">
            {{-- Moneda e impuestos --}}
            <div class="col-lg-6">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-header bg-white border-0 pt-3"><h6 class="fw-bold mb-0"><i class="bi bi-cash-stack text-success"></i> País, moneda e impuestos</h6></div>
                    <div class="card-body pt-2">
                        <div class="row g-3">
                            <div class="col-md-5">
                                <label class="form-label small">País</label>
                                <select data-search name="country" id="country" class="form-select" @disabled($regionLocked)>
                                    @foreach($countries as $code => $info)
                                        <option value="{{ $code }}" data-currency="{{ $info[1] }}" data-tz="{{ $info[2] }}" @selected(old('country', $setting->country) === $code)>{{ $info[0] }}</option>
                                    @endforeach
                                    <option value="" @selected(!old('country', $setting->country))>Sin indicar / otro</option>
                                </select>
                            </div>
                            <div class="col-md-7">
                                <label class="form-label small">Zona horaria</label>
                                <select data-search name="timezone" id="timezone" class="form-select" @disabled($regionLocked)>
                                    @foreach($timezones as $id => $label)
                                        <option value="{{ $id }}" @selected(old('timezone', $setting->timezoneName()) === $id)>{{ $label }}</option>
                                    @endforeach
                                </select>
                                <small class="text-muted">Hora actual del salón: {{ now($setting->timezoneName())->format('d/m/Y H:i') }}</small>
                            </div>
                            <div class="col-md-7">
                                <label class="form-label small">Moneda</label>
                                <select name="currency" id="currency" class="form-select" @disabled($regionLocked)>
                                    @foreach($currencies as $code => $info)
                                        <option value="{{ $code }}" data-symbol="{{ $info[1] }}" @selected(old('currency', $setting->currency) === $code)>{{ $code }} — {{ $info[0] }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-5">
                                <label class="form-label small">Símbolo</label>
                                <input type="text" name="currency_symbol" id="currency_symbol" class="form-control no-uppercase" maxlength="10" value="{{ old('currency_symbol', $setting->currency_symbol) }}" @disabled($regionLocked)>
                            </div>
                            @if($regionLocked)
                                <div class="col-12">
                                    <div class="alert alert-light border small py-2 px-3 mb-0">
                                        <i class="bi bi-lock"></i> El país, la zona horaria y la moneda los configura el administrador de la plataforma, porque cambiarlos afecta las ventas, la caja y los reportes ya registrados. Si necesitas cambiarlos, contáctalo.
                                    </div>
                                </div>
                            @endif
                            <div class="col-md-5">
                                <label class="form-label small">Nombre del impuesto</label>
                                <input type="text" name="tax_label" class="form-control" maxlength="30" value="{{ old('tax_label', $setting->tax_label) }}" placeholder="IVA">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small">Tasa (%)</label>
                                <input type="number" step="0.01" min="0" max="100" name="tax_rate" class="form-control no-uppercase" value="{{ old('tax_rate', $setting->tax_rate) }}">
                                <small class="text-muted">0 = sin impuesto.</small>
                            </div>
                            <div class="col-md-3 d-flex align-items-center pt-3">
                                <div class="form-check form-switch">
                                    <input class="form-check-input" type="checkbox" name="tax_included" value="1" id="tax_included" @checked(old('tax_included', $setting->tax_included))>
                                    <label class="form-check-label small" for="tax_included">Incluido en el precio</label>
                                </div>
                            </div>
                        </div>
                        <div class="alert alert-light border mt-3 mb-0 small">
                            <i class="bi bi-info-circle"></i> Con <strong>incluido</strong>, el precio del servicio ya contiene el impuesto y la venta solo lo desglosa.
                            Sin él, el impuesto se suma al total.
                        </div>
                    </div>
                </div>
            </div>

            {{-- Folios y operación --}}
            <div class="col-lg-6">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-header bg-white border-0 pt-3"><h6 class="fw-bold mb-0"><i class="bi bi-upc text-primary"></i> Folios y operación</h6></div>
                    <div class="card-body pt-2">
                        <div class="row g-3">
                            <div class="col-md-5">
                                <label class="form-label small">Prefijo de venta</label>
                                <input type="text" name="sale_prefix" id="sale_prefix" class="form-control" maxlength="10" value="{{ old('sale_prefix', $setting->sale_prefix) }}">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small">Dígitos</label>
                                <input type="number" min="1" max="12" name="sale_padding" id="sale_padding" class="form-control no-uppercase" value="{{ old('sale_padding', $setting->sale_padding) }}">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small">Ejemplo</label>
                                <div class="form-control bg-light" id="folio-preview">—</div>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small">Validez de una cotización (días)</label>
                                <input type="number" min="1" max="365" name="quote_valid_days" class="form-control no-uppercase" value="{{ old('quote_valid_days', $setting->quote_valid_days) }}">
                                <div class="form-text">Mientras está vigente se respetan sus precios al venderla.</div>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small">Plazo de una venta a crédito (días)</label>
                                <input type="number" min="1" max="365" name="receivable_default_days" class="form-control no-uppercase" value="{{ old('receivable_default_days', $setting->receivable_default_days) }}">
                                <div class="form-text">Se propone en el punto de venta; se puede cambiar en cada venta.</div>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small" for="gift_card_months"><i class="bi bi-gift"></i> Vigencia de una gift card (meses)</label>
                                <input type="number" min="0" max="120" name="gift_card_months" id="gift_card_months" class="form-control no-uppercase" value="{{ old('gift_card_months', $setting->gift_card_months) }}">
                                <div class="form-text">Se propone al venderla y se puede cambiar. 0 = no vencen.</div>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small" for="gift_card_amounts">Montos rápidos de gift card</label>
                                <input type="text" name="gift_card_amounts" id="gift_card_amounts" class="form-control no-uppercase" maxlength="100" placeholder="100,200,500" value="{{ old('gift_card_amounts', $setting->gift_card_amounts) }}">
                                <div class="form-text">Separados por coma. Aparecen como botones al venderla.</div>
                            </div>
                            <div class="col-12">
                                <div class="form-check form-switch">
                                    <input type="hidden" name="split_payments" value="0">
                                    <input class="form-check-input" type="checkbox" name="split_payments" value="1" id="split_payments"
                                           @checked(old('split_payments', $setting->split_payments || $setting->isMultiCurrency())) @disabled($setting->isMultiCurrency())>
                                    <label class="form-check-label" for="split_payments"><i class="bi bi-wallet2"></i> Permitir dividir el pago</label>
                                </div>
                                <div class="form-text">En la ventana de cobro del Punto de Venta aparece «Dividir en varios pagos»: por ejemplo, una parte en efectivo y el resto con QR o tarjeta.@if($setting->isMultiCurrency()) Como el salón cobra en varias monedas, siempre está permitido.@endif</div>
                            </div>
                            @if($setting->isMultiCurrency())
                                <div class="col-12">
                                    <div class="form-check form-switch">
                                        <input type="hidden" name="commission_in_payment_currency" value="0">
                                        <input class="form-check-input" type="checkbox" name="commission_in_payment_currency" value="1" id="commission_in_payment_currency"
                                               @checked(old('commission_in_payment_currency', $setting->commission_in_payment_currency))>
                                        <label class="form-check-label" for="commission_in_payment_currency">Pagar la comisión en la moneda en que pagó la clienta</label>
                                    </div>
                                    <div class="form-text">Si la clienta pagó en bolívares, esa parte de la comisión se paga en bolívares (al cambio del cobro). Apagado, todas las comisiones se pagan en la moneda base.</div>
                                </div>
                            @endif
                            <div class="col-md-6">
                                <label class="form-label small">Tolerancia de tardanza (min)</label>
                                <input type="number" min="0" max="120" name="attendance_tolerance_minutes" class="form-control no-uppercase" value="{{ old('attendance_tolerance_minutes', $setting->attendance_tolerance_minutes) }}">
                                <div class="form-text">Llegar dentro de este margen no cuenta como tarde.</div>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small">Duración base de cita (min)</label>
                                <input type="number" min="5" max="240" step="5" name="appointment_slot_minutes" class="form-control no-uppercase" value="{{ old('appointment_slot_minutes', $setting->appointment_slot_minutes) }}">
                            </div>
                            <div class="col-md-5 d-flex align-items-center pt-3">
                                <small class="text-muted"><i class="bi bi-lock"></i> Ventas, cobros y devoluciones siempre se registran en una caja abierta.</small>
                            </div>
                            @php
                                $denoms = collect($setting->denominations());
                                $fmtD = fn ($n) => rtrim(rtrim(number_format((float) $n, 2, '.', ''), '0'), '.');
                            @endphp
                            <div class="col-12"><hr class="my-1"><div class="fw-semibold small">Cierre de caja</div></div>
                            <div class="col-md-4">
                                <label class="form-label small">Al cerrar caja se cuenta</label>
                                <select name="cash_close_mode" class="form-select">
                                    @foreach(\App\Models\CompanySetting::CLOSE_MODES as $key => $label)
                                        <option value="{{ $key }}" @selected(old('cash_close_mode', $setting->cash_close_mode ?? 'monto') === $key)>{{ $label }}</option>
                                    @endforeach
                                </select>
                                <div class="form-text">Solo se cuenta el efectivo: las demás formas de pago se muestran aparte.</div>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small">Billetes</label>
                                <input type="text" name="bills" class="form-control no-uppercase" value="{{ old('bills', $denoms->where('kind', 'billete')->pluck('value')->map($fmtD)->implode(', ')) }}">
                                <div class="form-text">Separados por coma. Ej.: 200, 100, 50</div>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small">Monedas</label>
                                <input type="text" name="coins" class="form-control no-uppercase" value="{{ old('coins', $denoms->where('kind', 'moneda')->pluck('value')->map($fmtD)->implode(', ')) }}">
                                <div class="form-text">Decimales con punto. Ej.: 5, 2, 1, 0.50</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Reglas de redondeo --}}
            @php($stepNow = old('amount_step', \App\Models\CompanySetting::stepKey($setting->amount_step) ?? '0.01'))
            <div class="col-12">
                <div class="card border-0 shadow-sm" id="rounding-card">
                    <div class="card-header bg-white border-0 pt-3">
                        <h6 class="fw-bold mb-0"><i class="bi bi-123" style="color:#A85585"></i> Reglas de redondeo</h6>
                        <div class="small text-muted">De cuánto en cuánto se pueden escribir los montos en {{ $setting->currency_symbol ?: 'la moneda base' }}.</div>
                    </div>
                    <div class="card-body pt-2">
                        <div class="row g-2 rounding-options">
                            @foreach(\App\Models\CompanySetting::AMOUNT_STEPS as $key => [$name, $ok, $no])
                                <div class="col-sm-6 col-lg">
                                    <input type="radio" class="btn-check" name="amount_step" id="step-{{ $loop->index }}" value="{{ $key }}" @checked((string) $stepNow === (string) $key) data-step="{{ $key }}">
                                    <label class="rounding-option w-100 h-100" for="step-{{ $loop->index }}" data-test="step-{{ $key }}">
                                        <span class="d-flex justify-content-between align-items-start gap-2">
                                            <span class="fw-semibold">{{ $name }}</span>
                                            @if($key === '0.01')<span class="badge rounded-pill text-bg-light border">Recomendado</span>@endif
                                        </span>
                                        <span class="d-block small mt-1 text-success"><i class="bi bi-check-circle"></i> {{ $ok }}</span>
                                        <span class="d-block small text-danger {{ $no ? '' : 'invisible' }}"><i class="bi bi-x-circle"></i> {{ $no ?: '—' }}</span>
                                    </label>
                                </div>
                            @endforeach
                        </div>
                        @error('amount_step')<div class="text-danger small mt-1">{{ $message }}</div>@enderror

                        <div class="alert alert-warning small mt-3 mb-0 d-none" id="rounding-offenders" role="status"></div>

                        <div class="small text-muted mt-3">
                            <i class="bi bi-info-circle"></i>
                            Se aplica al <strong>escribir</strong> montos: precios de venta de servicios, productos, combos, paquetes y membresías, y en el
                            punto de venta (web y app) el precio, los descuentos, la propina, lo recibido y el anticipo.
                            No cambia lo ya guardado ni redondea lo que calcula el sistema (impuestos o descuentos en %), ni los pagos en otra moneda.
                        </div>
                    </div>
                </div>
            </div>

            {{-- Avisos de la campanita --}}
            <div class="col-12">
                <div class="card border-0 shadow-sm" id="notif-card">
                    <div class="card-header bg-white border-0 pt-3">
                        <h6 class="fw-bold mb-0"><i class="bi bi-bell" style="color:#A85585"></i> Notificaciones</h6>
                        <div class="small text-muted">Qué avisos muestra la campanita en este salón. Cada persona ve solo los de lo que su cargo puede ver.</div>
                    </div>
                    <div class="card-body pt-2">
                        <div class="row g-3">
                            @foreach(\App\Models\CompanySetting::NOTIFICATION_GROUPS as $key => [$label, $help])
                                <div class="col-md-6">
                                    <div class="form-check form-switch">
                                        <input type="hidden" name="notif[{{ $key }}]" value="0">
                                        <input class="form-check-input" type="checkbox" name="notif[{{ $key }}]" value="1" id="notif-{{ $key }}"
                                               @checked(old("notif.$key", $setting->notificationGroupOn($key)))>
                                        <label class="form-check-label fw-semibold" for="notif-{{ $key }}">{{ $label }}</label>
                                        <div class="small text-muted">{{ $help }}</div>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                        <div class="small text-muted mt-3"><i class="bi bi-info-circle"></i> Las novedades de Glamora se muestran siempre.</div>
                    </div>
                </div>
            </div>

            {{-- Facturación --}}
            <div class="col-12">
                <div class="card border-0 shadow-sm">
                    <div class="card-header bg-white border-0 pt-3"><h6 class="fw-bold mb-0"><i class="bi bi-receipt text-warning"></i> Datos de facturación</h6></div>
                    <div class="card-body pt-2">
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label small">Razón social</label>
                                <input type="text" name="invoice_business_name" class="form-control" maxlength="255" value="{{ old('invoice_business_name', $setting->invoice_business_name) }}" placeholder="{{ $company->name }}">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small">NIT / RUC</label>
                                <input type="text" name="invoice_nit" class="form-control" maxlength="30" value="{{ old('invoice_nit', $setting->invoice_nit) }}" placeholder="{{ $company->ruc }}">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small">Teléfono</label>
                                <input type="text" name="invoice_phone" class="form-control" maxlength="40" value="{{ old('invoice_phone', $setting->invoice_phone) }}" placeholder="{{ $company->phone }}">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small">Dirección</label>
                                <input type="text" name="invoice_address" class="form-control" maxlength="255" value="{{ old('invoice_address', $setting->invoice_address) }}" placeholder="{{ $company->address }}">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small">Pie del comprobante</label>
                                <textarea name="invoice_footer" rows="2" class="form-control" maxlength="500" placeholder="¡Gracias por tu visita!">{{ old('invoice_footer', $setting->invoice_footer) }}</textarea>
                            </div>
                        </div>
                        <small class="text-muted d-block mt-2">Si dejas un campo vacío se usan los datos de la empresa.</small>
                    </div>
                </div>
            </div>
        </div>

        <div class="d-flex justify-content-end gap-2 mt-4">
            <button class="btn btn-primary btn-lg"><i class="bi bi-check-lg"></i> Guardar preferencias</button>
        </div>
    </form>
    @endif
</div>
@endsection

@push('scripts')
<script>
(function () {
    var currency = document.getElementById('currency');
    var symbol = document.getElementById('currency_symbol');
    if (currency && symbol) {
        currency.addEventListener('change', function () {
            var s = this.options[this.selectedIndex].getAttribute('data-symbol');
            if (s) symbol.value = s;
        });
    }
    // Al cambiar el país se proponen su zona horaria y su moneda.
    var country = document.getElementById('country');
    var timezone = document.getElementById('timezone');
    if (country && timezone && currency) {
        country.addEventListener('change', function () {
            var opt = this.options[this.selectedIndex];
            var tz = opt.getAttribute('data-tz'), c = opt.getAttribute('data-currency');
            if (tz) timezone.value = tz;
            if (c && currency.value !== c) { currency.value = c; currency.dispatchEvent(new Event('change')); }
        });
    }

    var prefix = document.getElementById('sale_prefix');
    var padding = document.getElementById('sale_padding');
    var preview = document.getElementById('folio-preview');

    function renderFolio() {
        var n = Math.min(12, Math.max(1, parseInt(padding.value, 10) || 1));
        preview.textContent = (prefix.value || '') + String(1).padStart(n, '0');
    }

    if (prefix && padding && preview) {
        prefix.addEventListener('input', renderFolio);
        padding.addEventListener('input', renderFolio);
        renderFolio();
    }

    // Reglas de redondeo: avisa qué precios del catálogo no cumplirían la regla elegida.
    var prices = @json($catalogPrices ?? []);
    var offenders = document.getElementById('rounding-offenders');
    function fits(amount, step) {
        var c = Math.round(Math.abs(amount) * 100), s = Math.max(1, Math.round(step * 100));
        return c % s === 0;
    }
    function renderOffenders() {
        var picked = document.querySelector('input[name="amount_step"]:checked');
        if (!offenders || !picked) return;
        var step = parseFloat(picked.value);
        var bad = prices.filter(function (p) { return !fits(p[2], step); });
        if (!bad.length) { offenders.classList.add('d-none'); offenders.innerHTML = ''; return; }
        var esc = function (t) { var d = document.createElement('div'); d.textContent = t; return d.innerHTML; };
        var list = bad.slice(0, 8).map(function (p) {
            return '<li>' + esc(p[0]) + ' · ' + esc(p[1]) + ': <strong>' + Number(p[2]).toFixed(2) + '</strong></li>';
        }).join('');
        offenders.innerHTML = '<i class="bi bi-exclamation-triangle"></i> <strong>' + bad.length + (bad.length === 1 ? ' precio' : ' precios')
            + ' del catálogo no ' + (bad.length === 1 ? 'cumple' : 'cumplen') + ' esta regla.</strong> Se siguen vendiendo con su precio actual, '
            + 'pero al editarlos tendrás que ajustarlos.<ul class="mb-0 mt-1">' + list + '</ul>'
            + (bad.length > 8 ? '<div class="mt-1">… y ' + (bad.length - 8) + ' más.</div>' : '');
        offenders.classList.remove('d-none');
    }
    document.querySelectorAll('input[name="amount_step"]').forEach(function (r) { r.addEventListener('change', renderOffenders); });
    renderOffenders();
})();
</script>
<style>
    .rounding-option { display: block; cursor: pointer; border: 1px solid #e5e7eb; border-radius: .75rem; padding: .7rem .85rem; background: #fff; transition: border-color .15s, box-shadow .15s; }
    .rounding-option:hover { border-color: #d9b3c9; }
    .btn-check:checked + .rounding-option { border-color: #A85585; box-shadow: 0 0 0 .2rem rgba(168, 85, 133, .15); background: #fdf7fa; }
    .btn-check:focus-visible + .rounding-option { outline: 2px solid #A85585; outline-offset: 2px; }
</style>
@endpush
