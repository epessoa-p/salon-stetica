/**
 * Glamora · Vista «Día» del calendario con una columna por profesional.
 *
 * Es un plugin de FullCalendar (usa su barra, título y flechas). Las citas son
 * las del calendario (appointments.events, con personal_id y la hora de pared
 * del salón en `wall`); el horario de cada profesional llega de
 * appointments.team-day. Clic en un hueco → nueva cita con hora y profesional.
 *
 *   var team = GlTeamDay.create({ url, params: () => ({branch, personal_id}), calendar: () => cal, onSlot });
 *   new FullCalendar.Calendar(el, { plugins: [team.plugin], eventsSet: team.refresh, ... }) — vista 'teamDay'
 */
(function () {
    var HOUR = 64;                 // alto de una hora, en px
    var PALETTE = ['#A85585', '#2563eb', '#0d9488', '#db2777', '#7c3aed', '#ea580c', '#16a34a', '#0891b2', '#ca8a04', '#dc2626'];

    var esc = function (t) { var d = document.createElement('div'); d.textContent = t == null ? '' : String(t); return d.innerHTML; };
    var toMin = function (hm) { var p = String(hm || '0:0').split(':'); return (+p[0]) * 60 + (+p[1] || 0); };
    var hm = function (m) { return String(Math.floor(m / 60)).padStart(2, '0') + ':' + String(m % 60).padStart(2, '0'); };
    var color = function (id) { return id ? PALETTE[id % PALETTE.length] : '#9ca3af'; };
    var ymdLocal = function (d) { return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0'); };

    /** Reparte las citas que se cruzan en carriles para que no se tapen. */
    function lanes(items) {
        items.sort(function (a, b) { return a.from - b.from || b.to - a.to; });
        var groups = [], cur = null;
        items.forEach(function (it) {
            if (!cur || it.from >= cur.end) { cur = { end: it.to, items: [] }; groups.push(cur); }
            cur.end = Math.max(cur.end, it.to);
            var lane = 0;
            while (cur.items.some(function (o) { return o.lane === lane && o.to > it.from; })) lane++;
            it.lane = lane;
            cur.items.push(it);
        });
        groups.forEach(function (g) {
            var n = 1 + Math.max.apply(null, g.items.map(function (i) { return i.lane; }));
            g.items.forEach(function (i) { i.lanes = n; });
        });
        return items;
    }

    function plugin(opts) {
        var host = document.createElement('div');
        host.className = 'gtd';
        var cache = {}, timer = null, date = null;

        function load(d) {
            var params = Object.assign({ date: d }, opts.params ? opts.params() : {});
            var key = JSON.stringify(params);
            if (!cache[key]) {
                var qs = Object.keys(params).filter(function (k) { return params[k] !== '' && params[k] != null; })
                    .map(function (k) { return encodeURIComponent(k) + '=' + encodeURIComponent(params[k]); }).join('&');
                cache[key] = fetch(opts.url + '?' + qs, { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
                    .then(function (r) { return r.ok ? r.json() : { specialists: [] }; })
                    .catch(function () { delete cache[key]; return { specialists: [] }; });
            }
            return cache[key];
        }

        function render() {
            var d = date;
            var cal = opts.calendar();
            if (!d || !cal) return;
            load(d).then(function (data) {
                if (d !== date) return;
                var events = cal.getEvents().filter(function (e) {
                    var w = e.extendedProps.wall;
                    return e.display !== 'background' && w && w.date === d;
                });
                draw(d, data.specialists || [], events);
            });
        }

        function draw(d, staff, events) {
            var cols = staff.map(function (s) { return Object.assign({ events: [] }, s); });
            var byId = {};
            cols.forEach(function (c) { byId[c.id] = c; });
            var loose = { id: 0, name: 'Sin asignar', configured: false, off: null, blocks: [], events: [] };
            events.forEach(function (e) {
                var p = e.extendedProps, w = p.wall;
                var from = toMin(w.from), to = w.to ? toMin(w.to) : from + 30;
                if (to <= from) to = from + 30;
                var it = { e: e, p: p, from: from, to: to };
                (byId[p.personal_id] || loose).events.push(it);
            });
            if (loose.events.length) cols.push(loose);

            // Rango de horas: 08–20 como mínimo, ampliado por horarios y citas.
            var start = 8 * 60, end = 20 * 60;
            cols.forEach(function (c) {
                c.blocks.forEach(function (b) { start = Math.min(start, toMin(b.start)); end = Math.max(end, toMin(b.end)); });
                c.events.forEach(function (i) { start = Math.min(start, i.from); end = Math.max(end, i.to); });
            });
            start = Math.floor(start / 60) * 60;
            end = Math.min(24 * 60, Math.ceil(end / 60) * 60);
            var px = function (m) { return (m - start) / 60 * HOUR; };
            var height = px(end);

            if (!cols.length) {
                host.innerHTML = '<div class="gtd-empty"><i class="bi bi-people"></i> No hay profesionales activos en esta sucursal.</div>';
                return;
            }

            var head = '<div class="gtd-corner"></div>' + cols.map(function (c) {
                var n = c.events.length;
                var sub = c.off ? '<span class="gtd-off-tag">' + esc(c.off) + '</span>'
                    : (n ? n + (n === 1 ? ' cita' : ' citas') : (c.id && c.configured && !c.blocks.length ? 'No trabaja' : 'Sin citas'));
                return '<div class="gtd-colhead" title="' + esc(c.name) + '"><span class="gtd-dot" style="background:' + color(c.id) + '"></span>'
                    + '<span class="gtd-name">' + esc(c.name) + '</span><span class="gtd-sub">' + sub + (c.special ? ' · horario especial' : '') + '</span></div>';
            }).join('');

            var times = '';
            for (var m = start; m < end; m += 60) times += '<div class="gtd-time" style="top:' + px(m) + 'px">' + hm(m) + '</div>';

            var body = cols.map(function (c) {
                // Sin horario cargado (o «Sin asignar»): toda la columna disponible.
                var open = !c.off && (!c.configured || !c.id);
                var html = '<div class="gtd-col' + (open ? ' is-open' : '') + (c.off ? ' is-off' : '') + '" data-personal="' + (c.id || '') + '">';
                if (!open && !c.off) {
                    c.blocks.forEach(function (b) {
                        html += '<div class="gtd-block' + (c.special ? ' is-special' : '') + '" style="top:' + px(toMin(b.start)) + 'px;height:' + (px(toMin(b.end)) - px(toMin(b.start))) + 'px"></div>';
                    });
                }
                lanes(c.events).forEach(function (i) {
                    var col = i.e.backgroundColor || '#6b7280';
                    var w = 100 / i.lanes, h = Math.max(22, px(i.to) - px(i.from) - 2);
                    html += '<a class="gtd-event' + (h < 44 ? ' is-short' : '') + '" href="' + esc(i.e.url || '#') + '" data-event'
                        + ' style="top:' + (px(i.from) + 1) + 'px;height:' + h + 'px;left:calc(' + (i.lane * w) + '% + 2px);width:calc(' + w + '% - 4px);'
                        + 'border-left-color:' + col + ';background:' + col + '1f"'
                        + ' data-tip-id="' + esc(i.e.id) + '"'
                        + ' aria-label="' + esc(i.p.wall.from + (i.p.wall.to ? '–' + i.p.wall.to : '') + ' · ' + i.p.client + ' · ' + i.p.service + ' · ' + i.p.status_label) + '">'
                        + '<span class="gtd-ev-time">' + (i.p.outside ? '⚠ ' : '') + esc(i.p.wall.from) + (i.p.wall.to ? '–' + esc(i.p.wall.to) : '')
                        + (i.p.paid ? ' <span class="gtd-pay is-paid">✔ Cobrada</span>' : i.p.unpaid ? ' <span class="gtd-pay is-unpaid">Sin cobrar</span>' : '') + '</span>'
                        + '<span class="gtd-ev-client">' + esc(i.p.client) + '</span>'
                        + '<span class="gtd-ev-service">' + esc(i.p.service) + '</span></a>';
                });
                return html + '<div class="gtd-ghost" aria-hidden="true"></div></div>';
            }).join('');

            var now = new Date(), nowLine = '';
            if (ymdLocal(now) === d) {
                var nm = now.getHours() * 60 + now.getMinutes();
                if (nm >= start && nm <= end) nowLine = '<div class="gtd-now" style="top:' + px(nm) + 'px"></div>';
            }

            host.style.setProperty('--gtd-cols', cols.length);
            host.innerHTML = '<div class="gtd-scroll"><div class="gtd-grid">'
                + '<div class="gtd-head">' + head + '</div>'
                + '<div class="gtd-body" style="height:' + height + 'px;background-size:100% ' + (HOUR / 2) + 'px">'
                + '<div class="gtd-times">' + times + '</div>' + body + nowLine + '</div>'
                + '</div></div>';
            host.dataset.start = start;
        }

        // Hueco → nueva cita (hora redondeada a la media hora, con el profesional).
        function slotAt(col, y) {
            var start = +host.dataset.start;
            var m = start + Math.floor(y / (HOUR / 2)) * 30;
            return { time: hm(m), top: (m - start) / 60 * HOUR };
        }
        host.addEventListener('mousemove', function (ev) {
            var col = ev.target.closest('.gtd-col');
            host.querySelectorAll('.gtd-ghost.show').forEach(function (g) { if (!col || g.parentNode !== col) g.classList.remove('show'); });
            if (!col || ev.target.closest('[data-event]') || !opts.onSlot) return;
            var s = slotAt(col, ev.clientY - col.getBoundingClientRect().top);
            var g = col.querySelector('.gtd-ghost');
            g.style.top = s.top + 'px';
            g.textContent = '+ ' + s.time;
            g.classList.add('show');
        });
        host.addEventListener('mouseleave', function () {
            host.querySelectorAll('.gtd-ghost.show').forEach(function (g) { g.classList.remove('show'); });
        });
        host.addEventListener('click', function (ev) {
            var col = ev.target.closest('.gtd-col');
            if (!col || ev.target.closest('[data-event]') || !opts.onSlot) return;
            var s = slotAt(col, ev.clientY - col.getBoundingClientRect().top);
            opts.onSlot(date, s.time, col.dataset.personal || '');
        });

        var fcPlugin = FullCalendar.createPlugin({
            name: 'glamora-team-day',
            views: {
                teamDay: {
                    duration: { days: 1 },
                    classNames: ['gl-team-day'],
                    content: function (props) {
                        // dateProfile usa fechas «marcador» en UTC: la fecha de pared es su parte ISO.
                        date = props.dateProfile.currentRange.start.toISOString().slice(0, 10);
                        clearTimeout(timer);
                        timer = setTimeout(render, 0);
                        return { domNodes: [host] };
                    },
                },
            },
        });

        return {
            plugin: fcPlugin,
            // Tras recargar las citas (o cambiar el filtro): vuelve a dibujar con lo nuevo.
            refresh: function () { clearTimeout(timer); timer = setTimeout(render, 0); },
        };
    }

    window.GlTeamDay = { create: plugin };
})();
