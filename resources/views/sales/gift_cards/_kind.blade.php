{{--
    Venta o cortesía (al vender una suelta o al activar una de lote). Solo con
    el permiso gift-cards.courtesy. La cortesía oculta lo que tenga la clase
    .gc-pay (forma de pago y caja) y pide el motivo. Avisa con el evento «gc-kind».
--}}
@php $isCourtesy = (string) ($courtesyOld ?? '') === '1'; @endphp
<div class="mb-3">
    <div class="btn-group w-100" role="group" aria-label="Tipo">
        <input type="radio" class="btn-check" name="courtesy" id="gc-kind-sale" value="0" @checked(!$isCourtesy) autocomplete="off">
        <label class="btn btn-outline-primary" for="gc-kind-sale"><i class="bi bi-cash-coin"></i> Venta</label>
        <input type="radio" class="btn-check" name="courtesy" id="gc-kind-courtesy" value="1" @checked($isCourtesy) autocomplete="off">
        <label class="btn btn-outline-primary" for="gc-kind-courtesy"><i class="bi bi-gift"></i> Cortesía (regalo del salón)</label>
    </div>
    <div id="gc-courtesy-box" class="mt-2 {{ $isCourtesy ? '' : 'd-none' }}">
        <div class="alert alert-info small py-2 mb-2"><i class="bi bi-info-circle"></i> No entra dinero. Cuando la usen, el monto cuenta como descuento en el reporte de Ganancias.</div>
        <label class="form-label" for="gc-courtesy-reason">Motivo <span class="text-danger">*</span></label>
        <input type="text" name="courtesy_reason" id="gc-courtesy-reason" class="form-control no-uppercase" maxlength="255" value="{{ old('courtesy_reason') }}" placeholder="Por ejemplo: premio del sorteo de Instagram">
    </div>
</div>
<script>
(function () {
    const box = document.getElementById('gc-courtesy-box');
    const reason = document.getElementById('gc-courtesy-reason');
    function apply() {
        const on = document.getElementById('gc-kind-courtesy').checked;
        box.classList.toggle('d-none', !on);
        reason.required = on;
        // Solo se ocultan: con cortesía el servidor ignora la forma de pago y la caja.
        document.querySelectorAll('.gc-pay').forEach((el) => el.classList.toggle('d-none', on));
        document.dispatchEvent(new Event('gc-kind'));
    }
    document.querySelectorAll('[name=courtesy]').forEach((r) => r.addEventListener('change', apply));
    document.addEventListener('DOMContentLoaded', apply);
    if (document.readyState !== 'loading') apply();
})();
</script>
