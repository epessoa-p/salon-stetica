/*
 * Selects con búsqueda (Tom Select) y creación rápida, estándar de Glamora.
 *
 *   <select data-search>                       lista con buscador
 *   <select data-search data-search-url="…">   busca en el servidor (?q=) — listas grandes, p. ej. clientes
 *   <select data-search data-quick="#caja">     ofrece «+ Crear …» y abre la caja de alta rápida
 *   <select data-search data-create-later="categoría">  lo escrito que no existe queda como «new:NOMBRE»
 *        y el servidor lo crea al guardar el formulario. Aviso: un .gl-later-note junto al select.
 *   <select data-no-search>                    nunca se convierte
 *
 * El <select> original sigue siendo el que se envía: el formulario no cambia.
 * Los cambios que hagan otros scripts se reflejan solos: agregar/quitar
 * opciones, deshabilitar, o asignar select.value. Para algo más, GlSelect.refresh(el).
 *
 * Caja de alta rápida (un <div>, no un <form>, porque suele vivir dentro de otro form):
 *   <div data-quick-box data-url="(ruta store)" data-label="cliente" hidden>
 *     <input data-name="full_name" data-prefill> …  <input type="hidden" data-name="_token" value="…">
 *     <div data-quick-error></div> <button data-quick-save> <button data-quick-cancel>
 *   </div>
 *   data-company-from="#company_id": envía company_id desde ese campo (super admin).
 *   El servidor responde JSON {id, text}: la opción se agrega y queda elegida.
 */
(function () {
    'use strict';
    if (window.GlSelect) return;

    var esc = function (s) {
        return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    };
    var valueDesc = Object.getOwnPropertyDescriptor(HTMLSelectElement.prototype, 'value');

    function enhance(el) {
        if (!el || el.tomselect || el.multiple && !el.hasAttribute('data-search')) return;
        if (el.hasAttribute('data-no-search') || typeof TomSelect === 'undefined') return;

        var url = el.getAttribute('data-search-url');
        var quick = el.getAttribute('data-quick');
        var quickBox = quick ? document.querySelector(quick) : null;
        var label = (quickBox && quickBox.getAttribute('data-label')) || '';
        var empty = el.querySelector('option[value=""]');
        var later = el.getAttribute('data-create-later');

        var settings = {
            allowEmptyOption: true,
            maxOptions: 500,
            create: false,
            placeholder: empty ? empty.textContent.trim() : 'Buscar…',
            searchField: ['text', 'sub'],
            dropdownParent: el.closest('.modal') ? null : 'body',
            onDropdownOpen: function () { this.control_input.focus(); },
            render: {
                no_results: function () { return '<div class="no-results">Sin resultados</div>'; },
                loading: function () { return '<div class="ts-loading"><span class="spinner-border spinner-border-sm"></span> Buscando…</div>'; },
                option: function (d, e) {
                    return '<div>' + e(d.text) + (d.sub ? '<div class="ts-sub">' + e(d.sub) + '</div>' : '') + '</div>';
                },
                item: function (d, e) { return '<div>' + e(d.text) + '</div>'; },
                option_create: function (d, e) {
                    return '<div class="create"><i class="bi bi-plus-circle"></i> Crear ' + e(label) + ' <strong>«' + e(d.input) + '»</strong></div>';
                }
            }
        };

        if (url) {
            settings.valueField = 'value';
            settings.labelField = 'text';
            settings.preload = 'focus';
            settings.loadThrottle = 250;
            settings.shouldLoad = function () { return true; };
            settings.load = function (q, cb) {
                var self = this;
                fetch(url + (url.indexOf('?') < 0 ? '?' : '&') + 'q=' + encodeURIComponent(q), { headers: { Accept: 'application/json' } })
                    .then(function (r) { return r.json(); })
                    .then(function (rows) { self.clearOptions(); cb(rows); })
                    .catch(function () { cb(); });
            };
        }
        if (quickBox) {
            settings.create = function (input, cb) { cb(); GlSelect.openQuick(quickBox, el, input); };
            settings.createFilter = function (input) { return input.trim().length >= 2; };
            settings.persist = false;
        }

        if (later !== null && !quickBox) {
            var known = function (t) {
                t = t.trim().toLocaleUpperCase();
                return Object.keys(settings._ts.options).some(function (k) { return String(settings._ts.options[k].text).trim().toLocaleUpperCase() === t; });
            };
            settings.create = function (input) {
                var t = input.trim().replace(/\s+/g, ' ').toLocaleUpperCase();
                return { value: 'new:' + t, text: t };
            };
            settings.createFilter = function (input) { return input.trim().length >= 2 && !known(input); };
            settings.render.option_create = function (d, e) {
                return '<div class="create"><i class="bi bi-plus-circle"></i> Agregar ' + e(later) + ' <strong>«' + e(d.input.toLocaleUpperCase()) + '»</strong>'
                    + '<div class="ts-sub">Se guardará automáticamente al guardar</div></div>';
            };
            settings.render.item = function (d, e) {
                return '<div>' + e(d.text) + (String(d.value).indexOf('new:') === 0 ? ' <span class="badge gl-later-badge">nueva</span>' : '') + '</div>';
            };
        }

        var ts = new TomSelect(el, settings);
        settings._ts = ts;
        if (later !== null && !quickBox) {
            var note = el.parentNode.querySelector('.gl-later-note');
            var paint = function () {
                if (!note) return;
                var v = valueDesc.get.call(el);
                var isNew = v.indexOf('new:') === 0;
                note.classList.toggle('is-pending', isNew);
                note.innerHTML = isNew
                    ? '<i class="bi bi-plus-circle"></i> ' + esc(later.charAt(0).toUpperCase() + later.slice(1)) + ' nueva «' + esc(v.slice(4)) + '»: se guardará automáticamente al guardar.'
                    : '<i class="bi bi-info-circle"></i> ' + esc(note.getAttribute('data-idle') || ('¿No está? Escríbela y se guardará automáticamente.'));
            };
            el.addEventListener('change', paint);
            paint();
        }
        if (el.classList.contains('is-invalid')) ts.wrapper.classList.add('is-invalid');

        // Cambios hechos por otros scripts sobre el <select> original.
        // (Con búsqueda en el servidor la lista vive en Tom Select: solo se mira «disabled».)
        var sameOptions = function () {
            var mine = Array.prototype.map.call(el.options, function (o) { return o.value; }).sort().join('\u0001');
            return mine === Object.keys(ts.options).sort().join('\u0001');
        };
        // Tom Select también escribe en el <select> al sincronizar: lo que cambie mientras
        // sincronizamos se descarta (takeRecords), si no sería un bucle.
        var obs = new MutationObserver(function (muts) {
            if (!url && muts.some(function (m) { return m.type === 'childList'; }) && !sameOptions()) {
                var v = valueDesc.get.call(el);
                ts.clear(true);
                ts.clearOptions();
                ts.sync();
                if (v !== '' && ts.options[v]) ts.setValue(v, true);
            }
            if (el.disabled !== ts.isDisabled) { el.disabled ? ts.disable() : ts.enable(); }
            obs.takeRecords();
        });
        obs.observe(el, { childList: true, attributes: true, attributeFilter: ['disabled'] });

        Object.defineProperty(el, 'value', {
            configurable: true,
            get: function () { return valueDesc.get.call(el); },
            set: function (v) { valueDesc.set.call(el, v); if (ts.getValue() !== String(v)) ts.setValue(String(v), true); }
        });
        return ts;
    }

    function scan(root) {
        (root || document).querySelectorAll('select[data-search]').forEach(enhance);
    }

    var GlSelect = {
        enhance: enhance,
        scan: scan,
        refresh: function (el) { if (el && el.tomselect) { el.tomselect.clearOptions(); el.tomselect.sync(); } },
        /** Agrega una opción (si no está) y la deja elegida, disparando «change». */
        select: function (el, value, text) {
            value = String(value);
            if (el.tomselect) {
                el.tomselect.addOption({ value: value, text: text });
                el.tomselect.setValue(value);
            } else {
                if (!el.querySelector('option[value="' + value.replace(/"/g, '') + '"]')) el.add(new Option(text, value));
                valueDesc.set.call(el, value);
                el.dispatchEvent(new Event('change', { bubbles: true }));
            }
        },
        openQuick: function (box, select, text) {
            box._select = select;
            box.hidden = false;
            box.querySelectorAll('[data-name]').forEach(function (i) { if (i.type !== 'hidden') i.value = ''; });
            var err = box.querySelector('[data-quick-error]');
            if (err) { err.textContent = ''; err.hidden = true; }
            var first = box.querySelector('[data-prefill]') || box.querySelector('input:not([type=hidden])');
            if (first) {
                if (text) first.value = first.classList.contains('no-uppercase') ? text : text.toLocaleUpperCase();
                setTimeout(function () { first.focus(); }, 30);
            }
        }
    };
    window.GlSelect = GlSelect;

    // ---- Cajas de alta rápida ----
    function saveQuick(box) {
        var btn = box.querySelector('[data-quick-save]');
        var err = box.querySelector('[data-quick-error]');
        var data = new FormData();
        box.querySelectorAll('[data-name]').forEach(function (i) { data.append(i.getAttribute('data-name'), i.value); });
        var from = box.getAttribute('data-company-from');
        if (from && document.querySelector(from)) data.append('company_id', document.querySelector(from).value);
        if (btn) { btn.disabled = true; btn.dataset.html = btn.innerHTML; btn.innerHTML = '<span class="spinner-border spinner-border-sm"></span> Guardando…'; }
        fetch(box.getAttribute('data-url'), { method: 'POST', body: data, headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
            .then(function (r) { return r.json().then(function (j) { return { ok: r.ok, j: j }; }); })
            .then(function (res) {
                if (!res.ok) {
                    var msgs = res.j.errors ? Object.values(res.j.errors).flat() : [res.j.message || 'No se pudo guardar.'];
                    if (err) { err.innerHTML = msgs.map(esc).join('<br>'); err.hidden = false; }
                    return;
                }
                var select = box._select || document.querySelector(box.getAttribute('data-for'));
                if (select) GlSelect.select(select, res.j.id, res.j.text);
                box.hidden = true;
                if (window.GlToast) window.GlToast(res.j.message || 'Guardado.');
            })
            .catch(function () { if (err) { err.textContent = 'No se pudo guardar. Revisa tu conexión.'; err.hidden = false; } })
            .finally(function () { if (btn) { btn.disabled = false; btn.innerHTML = btn.dataset.html; } });
    }

    document.addEventListener('click', function (e) {
        var save = e.target.closest('[data-quick-save]');
        if (save) { e.preventDefault(); saveQuick(save.closest('[data-quick-box]')); return; }
        var cancel = e.target.closest('[data-quick-cancel]');
        if (cancel) { e.preventDefault(); cancel.closest('[data-quick-box]').hidden = true; return; }
        // Botón «+ Nuevo» al lado de la etiqueta: data-quick-open="#caja" data-for="#select".
        var open = e.target.closest('[data-quick-open]');
        if (open) {
            e.preventDefault();
            var box = document.querySelector(open.getAttribute('data-quick-open'));
            if (box) GlSelect.openQuick(box, document.querySelector(open.getAttribute('data-for')), '');
        }
    });
    // Enter dentro de la caja guarda la caja, no el formulario de afuera.
    document.addEventListener('keydown', function (e) {
        if (e.key !== 'Enter') return;
        var box = e.target.closest && e.target.closest('[data-quick-box]');
        if (box && e.target.tagName !== 'TEXTAREA') { e.preventDefault(); saveQuick(box); }
    });

    // Aviso breve abajo a la derecha.
    window.GlToast = window.GlToast || function (msg, kind) {
        var t = document.createElement('div');
        t.className = 'gl-toast gl-toast-' + (kind || 'ok');
        t.innerHTML = '<i class="bi ' + (kind === 'error' ? 'bi-exclamation-circle' : 'bi-check-circle') + '"></i> ' + esc(msg);
        document.body.appendChild(t);
        setTimeout(function () { t.classList.add('show'); }, 10);
        setTimeout(function () { t.classList.remove('show'); setTimeout(function () { t.remove(); }, 300); }, 3200);
    };

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', function () { scan(); });
    else scan();
    // Selects que aparecen después (filas nuevas, modales cargados por AJAX).
    new MutationObserver(function (muts) {
        muts.forEach(function (m) {
            m.addedNodes.forEach(function (n) {
                if (n.nodeType !== 1) return;
                if (n.matches('select[data-search]')) enhance(n); else if (n.querySelector) scan(n);
            });
        });
    }).observe(document.documentElement, { childList: true, subtree: true });
})();
