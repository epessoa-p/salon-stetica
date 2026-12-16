{{--
    Modal «Cambiar periodo» de un pago confirmado.
    Se abre con un botón que lleva: data-bs-toggle="modal" data-bs-target="#payment-period"
    y los data-* de SubscriptionPayment::periodData() (ver _period_button).
--}}
<div class="modal fade" id="payment-period" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content border-0 shadow" method="POST" id="payment-period-form" data-test="period-form">
            @csrf
            @method('PUT')
            <div class="modal-header border-0 pb-0">
                <h5 class="modal-title fw-bold"><i class="bi bi-calendar-range text-primary"></i> Cambiar periodo del pago</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <div class="small text-muted mb-3" id="pp-summary"></div>
                <div class="row g-2">
                    <div class="col-6">
                        <label class="form-label small mb-1" for="pp-start">Desde</label>
                        <input type="date" class="form-control no-uppercase" name="period_start" id="pp-start" required>
                    </div>
                    <div class="col-6">
                        <label class="form-label small mb-1" for="pp-end">Hasta</label>
                        <input type="date" class="form-control no-uppercase" name="period_end" id="pp-end" required>
                    </div>
                </div>
                <div class="d-flex flex-wrap gap-2 mt-2">
                    <button type="button" class="btn btn-sm btn-light border" id="pp-from-paid" data-test="period-from-paid">
                        <i class="bi bi-magic"></i> Desde la fecha de pago (<span id="pp-days"></span> días)
                    </button>
                    <span class="small text-muted align-self-center" id="pp-length"></span>
                </div>
                <div class="mt-3">
                    <label class="form-label small mb-1" for="pp-reason">Motivo <span class="text-muted">(opcional, queda en las notas del pago)</span></label>
                    <input type="text" class="form-control" name="reason" id="pp-reason" maxlength="500" placeholder="Ej.: se descuentan los días de prueba">
                </div>
                <div class="alert small mt-3 mb-0" id="pp-preview" data-test="period-preview"></div>
            </div>
            <div class="modal-footer border-0 pt-0">
                <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-primary"><i class="bi bi-save"></i> Guardar periodo</button>
            </div>
        </form>
    </div>
</div>

@push('scripts')
<script>
(function () {
    var modal = document.getElementById('payment-period');
    if (!modal) return;
    var $ = function (id) { return document.getElementById(id); };
    var DAY = 86400000, data = {};
    var parse = function (s) { var p = (s || '').split('-'); return p.length === 3 ? Date.UTC(+p[0], +p[1] - 1, +p[2]) : NaN; };
    var iso = function (t) { return new Date(t).toISOString().slice(0, 10); };
    var fmt = function (t) { var d = new Date(t); return ('0' + d.getUTCDate()).slice(-2) + '/' + ('0' + (d.getUTCMonth() + 1)).slice(-2) + '/' + d.getUTCFullYear(); };

    function preview() {
        var s = parse($('pp-start').value), e = parse($('pp-end').value), box = $('pp-preview');
        if (isNaN(s) || isNaN(e) || e <= s) {
            $('pp-length').textContent = '';
            box.className = 'alert alert-danger small mt-3 mb-0';
            box.textContent = 'El fin del periodo debe ser posterior al inicio.';
            return;
        }
        $('pp-length').textContent = 'Cubre ' + Math.round((e - s) / DAY) + ' días.';
        var delta = Math.round((e - parse(data.end)) / DAY);
        var subEnd = parse(data.subEnd) + delta * DAY, today = parse(data.today);
        var left = Math.round((subEnd - today) / DAY);
        var text = delta === 0 ? 'El vencimiento no cambia: ' + fmt(subEnd) + '.'
            : 'La suscripción pasa a vencer el ' + fmt(subEnd) + ' (' + (delta > 0 ? '+' : '−') + Math.abs(delta) + ' días).';
        if (delta !== 0 && +data.later > 0) text += ' Los ' + data.later + ' pago(s) posteriores se corren lo mismo.';
        var level = 'info';
        if (left < 0) {
            level = 'danger';
            text += ' Ojo: quedaría vencida hace ' + Math.abs(left) + ' día(s); el salón entra en gracia o queda bloqueado.';
        } else {
            text += ' Quedan ' + left + ' día(s).';
        }
        box.className = 'alert alert-' + level + ' small mt-3 mb-0';
        box.textContent = text;
    }

    modal.addEventListener('show.bs.modal', function (ev) {
        data = Object.assign({}, ev.relatedTarget.dataset);
        $('payment-period-form').action = data.periodAction;
        $('pp-summary').textContent = data.summary;
        $('pp-start').value = data.start;
        $('pp-end').value = data.end;
        $('pp-days').textContent = data.days;
        $('pp-reason').value = '';
        preview();
    });
    // Al mover el inicio, el fin se corre igual (se mantiene la duración); el fin se puede ajustar aparte.
    $('pp-start').addEventListener('change', function () {
        var s = parse(this.value), len = parse(data.end) - parse(data.start);
        if (!isNaN(s)) $('pp-end').value = iso(s + len);
        preview();
    });
    $('pp-end').addEventListener('change', preview);
    $('pp-from-paid').addEventListener('click', function () {
        var s = parse(data.paid);
        if (isNaN(s)) return;
        $('pp-start').value = iso(s);
        $('pp-end').value = iso(s + (+data.days) * DAY);
        preview();
    });
})();
</script>
@endpush
