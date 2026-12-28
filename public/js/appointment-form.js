/*
 * Formulario de cita (página y modal «Nueva cita»).
 *  - GlAppointment.init(form): el servicio completa precio y duración; muestra
 *    el horario y las citas del profesional en la fecha elegida.
 *  - GlAppointment.open({date, time, personal_id}): abre el modal y guarda por AJAX.
 *    Al guardar dispara el evento «appointment:saved» en document.
 * El <form> lleva data-availability-url y, al editar, data-ignore (id de la cita).
 */
(function () {
    'use strict';
    if (window.GlAppointment) return;

    var days = ['domingo', 'lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado'];
    function esc(s) { return String(s == null ? '' : s).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); }
    function minutes(hhmm) { var p = hhmm.split(':'); return +p[0] * 60 + +p[1]; }

    function init(form) {
        if (!form || form._glAppt) return;
        form._glAppt = true;
        var $ = function (sel) { return form.querySelector(sel); };
        var service = $('[name="service_id"]'), price = $('[name="price"]'), duration = $('[name="duration_minutes"]');
        var person = $('[name="personal_id"]'), startsAt = $('[name="starts_at"]'), panel = $('#availability');
        var url = form.getAttribute('data-availability-url');
        var ignore = form.getAttribute('data-ignore');

        function selectedOpt() { return service.options[service.selectedIndex] || service.options[0]; }

        service.addEventListener('change', function () {
            var opt = selectedOpt();
            var p = opt.getAttribute('data-price'), d = opt.getAttribute('data-duration');
            // Solo autocompleta si el campo está vacío, para no pisar valores manuales.
            if (p && price && !price.value) price.value = p;
            if (d && duration && !duration.value) duration.value = d;
            refresh();
        });

        function refresh() {
            if (!panel || !url) return;
            if (!person.value || !startsAt.value) { panel.classList.add('d-none'); return; }
            var date = startsAt.value.slice(0, 10);
            fetch(url + '?personal_id=' + person.value + '&date=' + date + (ignore ? '&ignore=' + ignore : ''), { headers: { Accept: 'application/json' } })
                .then(function (r) { return r.json(); })
                .then(function (d) { if (d) render(d, date); })
                .catch(function () { panel.classList.add('d-none'); });
        }

        function render(d, date) {
            var dt = new Date(date + 'T00:00');
            var head = '<strong>' + esc(d.name) + '</strong> · ' + days[dt.getDay()] + ' ' + date.split('-').reverse().join('/') + ': ';
            // Misma regla que el servidor: duración indicada, si no la del servicio, si no 30 min.
            var serviceDuration = parseInt(selectedOpt().getAttribute('data-duration'), 10);
            var from = minutes(startsAt.value.slice(11, 16));
            var to = from + (parseInt(duration.value, 10) || serviceDuration || 30);
            var state = 'info', schedule;

            if (d.off) {
                schedule = '<span class="text-danger">no trabaja (' + esc(d.off) + ')</span>';
                state = 'warning';
            } else if (!d.configured && !d.special) {
                schedule = '<span class="text-muted">sin horario cargado (sin restricción)</span>';
            } else if (!d.blocks.length) {
                schedule = '<span class="text-danger">no trabaja ese día</span>';
                state = 'warning';
            } else {
                schedule = d.blocks.map(function (b) { return b.start + '–' + b.end; }).join(' y ') + (d.special ? ' <span class="badge bg-warning text-dark">horario especial</span>' : '');
                var fits = d.blocks.some(function (b) { return from >= minutes(b.start) && to <= minutes(b.end); });
                if (!fits) { schedule += ' · <span class="text-danger">la hora elegida queda fuera</span>'; state = 'warning'; }
            }

            var clash = false;
            var busy = d.busy.length
                ? '<div class="mt-1 text-muted">Ocupado: ' + d.busy.map(function (b) {
                    var hit = from < minutes(b.end) && to > minutes(b.start);
                    if (hit) clash = true;
                    return '<span class="badge ' + (hit ? 'bg-danger' : 'bg-light text-dark border') + '">' + b.start + '–' + b.end + '</span> ' + esc(b.label);
                }).join(' · ') + '</div>'
                : '<div class="mt-1 text-muted">Sin citas ese día.</div>';
            if (clash) state = 'danger';

            panel.className = 'small rounded-3 border p-2 border-' + state + ' bg-' + state + '-subtle';
            panel.innerHTML = '<i class="bi bi-clock"></i> ' + head + schedule + busy
                + (clash ? '<div class="mt-1 text-danger fw-semibold"><i class="bi bi-x-octagon"></i> Choca con otra cita: no se podrá guardar.</div>' : '');
        }

        // Al elegir especialista, su sucursal queda elegida (si está en la lista; se puede cambiar).
        var branch = $('[name="branch_id"]');
        if (person && branch) {
            person.addEventListener('change', function () {
                var opt = person.options[person.selectedIndex];
                var b = opt && opt.getAttribute('data-branch');
                if (b && branch.querySelector('option[value="' + b + '"]')) branch.value = b;
            });
        }

        [person, startsAt, duration].forEach(function (el) { el && el.addEventListener('change', refresh); });
        refresh();
    }

    // ---------------- Modal «Nueva cita» ----------------
    var modal, bsModal;

    function showErrors(form, errors) {
        var box = form.querySelector('[data-form-errors]');
        var outside = form.querySelector('[data-outside-box]');
        form.querySelectorAll('.is-invalid').forEach(function (el) { el.classList.remove('is-invalid'); });
        outside.innerHTML = '';
        var general = [];
        Object.keys(errors).forEach(function (k) {
            if (k === 'outside_schedule') {
                outside.innerHTML = '<div class="alert alert-warning mt-2 mb-0 py-2"><div><i class="bi bi-exclamation-triangle-fill"></i> ' + esc(errors[k][0]) + '</div>'
                    + '<div class="form-check mt-1"><input class="form-check-input" type="checkbox" name="force_outside" value="1" id="force_outside">'
                    + '<label class="form-check-label fw-semibold" for="force_outside">Agendar de todos modos</label></div></div>';
                return;
            }
            var field = form.querySelector('[name="' + k + '"]');
            if (field) {
                field.classList.add('is-invalid');
                if (field.tomselect) field.tomselect.wrapper.classList.add('is-invalid');
            }
            general = general.concat(errors[k]);
        });
        box.innerHTML = general.length ? '<ul class="mb-0 ps-3">' + general.map(function (m) { return '<li>' + esc(m) + '</li>'; }).join('') + '</ul>' : '';
        box.hidden = !general.length;
        (general.length ? box : outside).scrollIntoView({ block: 'nearest', behavior: 'smooth' });
    }

    function submit(form) {
        var btn = form.querySelector('[type="submit"]');
        btn.disabled = true;
        var html = btn.innerHTML;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm"></span> Guardando…';
        fetch(form.action, { method: 'POST', body: new FormData(form), headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
            .then(function (r) { return r.json().then(function (j) { return { status: r.status, j: j }; }); })
            .then(function (res) {
                if (res.status === 201 || res.status === 200) {
                    bsModal.hide();
                    window.GlToast && window.GlToast(res.j.message || 'Cita registrada.');
                    document.dispatchEvent(new CustomEvent('appointment:saved', { detail: res.j }));
                    return;
                }
                if (res.status === 419) { showErrors(form, { _: ['La sesión expiró. Recarga la página.'] }); return; }
                showErrors(form, res.j.errors || { _: [res.j.message || 'No fue posible registrar la cita.'] });
            })
            .catch(function () { showErrors(form, { _: ['No se pudo guardar. Revisa tu conexión.'] }); })
            .finally(function () { btn.disabled = false; btn.innerHTML = html; });
    }

    function open(opts) {
        modal = modal || document.getElementById('appointmentModal');
        if (!modal) return false;
        bsModal = bsModal || new bootstrap.Modal(modal);
        var body = modal.querySelector('.modal-body-slot');
        body.innerHTML = '<div class="text-center text-muted py-5"><span class="spinner-border spinner-border-sm"></span> Cargando…</div>';
        bsModal.show();
        var params = new URLSearchParams({ modal: 1 });
        Object.keys(opts || {}).forEach(function (k) { if (opts[k]) params.set(k, opts[k]); });
        fetch(modal.getAttribute('data-url') + '?' + params.toString(), { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
            .then(function (r) { if (!r.ok) throw new Error(r.status); return r.text(); })
            .then(function (html) {
                body.innerHTML = html;
                var form = body.querySelector('form');
                init(form);
                form.addEventListener('submit', function (e) { e.preventDefault(); submit(form); });
                var client = form.querySelector('[name="client_id"]');
                // Abre directo el buscador de clientes: es lo primero que se elige.
                setTimeout(function () { if (client && client.tomselect) client.tomselect.focus(); }, 350);
            })
            .catch(function () { body.innerHTML = '<div class="alert alert-danger m-3">No se pudo abrir el formulario.</div>'; });
        return true;
    }

    window.GlAppointment = { init: init, open: open };

    // Cualquier enlace con data-appointment-modal abre el modal (si no hay modal, sigue el enlace).
    document.addEventListener('click', function (e) {
        var a = e.target.closest('[data-appointment-modal]');
        if (!a) return;
        if (open({})) e.preventDefault();
    });
})();
