@extends('layouts.app')

@section('title', 'Calendario')

@section('page')
<div class="container-fluid">
    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
        <div>
            <h1 class="mb-1"><i class="bi bi-calendar-week"></i> Calendario</h1>
            <p class="text-muted mb-0">Agenda de citas. Haz clic en un día para crear una cita.</p>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('appointments.index') }}" class="btn btn-outline-primary"><i class="bi bi-list-ul"></i> Lista</a>
            <a href="{{ route('appointments.create') }}" class="btn btn-primary" data-appointment-modal><i class="bi bi-plus-circle"></i> Nueva Cita</a>
        </div>
    </div>

    @if($noCompany)
        <div class="alert alert-info d-flex align-items-center gap-2">
            <i class="bi bi-info-circle-fill"></i> La agenda se gestiona dentro de una empresa. Selecciona o ingresa a una empresa para ver su calendario.
        </div>
    @else
        @include('layouts.partials.branch_filter')
        <div class="card border-0 shadow-sm">
            <div class="card-body">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                    <div class="d-flex align-items-center gap-2">
                        <label for="cal-person" class="small text-muted mb-0 text-nowrap"><i class="bi bi-person-badge"></i> Profesional</label>
                        <select id="cal-person" class="form-select form-select-sm" style="min-width: 220px;">
                            <option value="">Todo el equipo</option>
                            @foreach($specialists as $sp)<option value="{{ $sp->id }}">{{ $sp->full_name }}</option>@endforeach
                        </select>
                    </div>
                    <div class="small text-muted d-none" id="cal-schedule-legend">
                        <span style="width:12px;height:12px;border-radius:3px;background:#10b98140;display:inline-block;"></span> Horario
                        <span class="ms-2" style="width:12px;height:12px;border-radius:3px;background:#f59e0b40;display:inline-block;"></span> Horario especial
                        <span class="ms-2" style="width:12px;height:12px;border-radius:3px;background:#9ca3af55;display:inline-block;"></span> Libre
                    </div>
                </div>
                {{-- Leyenda de estados --}}
                <div class="d-flex flex-wrap gap-3 mb-3 small">
                    @foreach(\App\Models\Appointment::STATUSES as $meta)
                        <span class="d-inline-flex align-items-center gap-1">
                            <span style="width:12px;height:12px;border-radius:3px;background:{{ $meta[1] }};display:inline-block;"></span>
                            {{ $meta[0] }}
                        </span>
                    @endforeach
                </div>
                <div id="calendar"></div>
            </div>
        </div>
    @endif
</div>
@if(!$noCompany && auth()->user()->hasPermissionInCompany('appointments.create', auth()->user()->getCurrentCompany()))
    @include('scheduling.appointments._modal')
@endif
@endsection

@if(!$noCompany)
@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/fullcalendar@6.1.15/index.global.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/fullcalendar@6.1.15/locales-all.global.min.js"></script>
<script src="{{ asset('js/team-day.js') }}?v={{ filemtime(public_path('js/team-day.js')) }}"></script>
<script>
    document.addEventListener('DOMContentLoaded', function () {
        var el = document.getElementById('calendar');
        if (!el || typeof FullCalendar === 'undefined') return;

        var person = document.getElementById('cal-person');
        // Recuerda el profesional elegido entre visitas.
        try { person.value = localStorage.getItem('calPerson') || ''; } catch (e) {}

        function newAppointment(date, time, personalId) {
            var opts = { date: date, time: time || '', personal_id: personalId || '' };
            if (!(window.GlAppointment && GlAppointment.open(opts))) {
                window.location = '{{ route('appointments.create') }}?date=' + date + (personalId ? '&personal_id=' + personalId : '');
            }
        }

        // Vista «Día»: una columna por profesional, con su horario y sus citas.
        var team = GlTeamDay.create({
            url: '{{ route('appointments.team-day') }}',
            params: function () { return { branch: {{ (int) $branchId }}, personal_id: person.value }; },
            calendar: function () { return calendar; },
            onSlot: newAppointment,
        });

        var calendar = new FullCalendar.Calendar(el, {
            plugins: [team.plugin],
            initialView: (function () { try { return localStorage.getItem('calView') || 'dayGridMonth'; } catch (e) { return 'dayGridMonth'; } })(),
            datesSet: function (info) { try { localStorage.setItem('calView', info.view.type); } catch (e) {} },
            locale: 'es',
            firstDay: 1,
            eventsSet: team.refresh,
            // Textos fijos: no dependen de que cargue el archivo de idiomas.
            buttonText: { today: 'Hoy', month: 'Mes', week: 'Semana', day: 'Día', list: 'Lista', teamDay: 'Día' },
            views: { teamDay: { buttonText: 'Día', titleFormat: { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' } } },
            buttonHints: { prev: 'Anterior', next: 'Siguiente', today: 'Ir a hoy' },
            viewHints: 'Vista de $0',
            allDayText: 'Todo el día',
            moreLinkText: function (n) { return '+ ' + n + ' más'; },
            noEventsText: 'No hay citas para mostrar',
            height: 'auto',
            headerToolbar: {
                left: 'prev,next today',
                center: 'title',
                right: 'dayGridMonth,timeGridWeek,teamDay'
            },
            // Citas (filtradas por profesional) y, si se elige uno, su horario de fondo.
            eventSources: [
                { url: '{{ route('appointments.events') }}', extraParams: function () { return { personal_id: person.value, branch: {{ (int) $branchId }} }; } },
                { url: '{{ route('appointments.schedule-events') }}', extraParams: function () { return { personal_id: person.value }; } }
            ],
            eventDisplay: 'block',
            // Tooltip con el detalle de la cita (ver «Tooltip» más abajo).
            eventDidMount: function (info) {
                if (info.event.display === 'background' || !info.event.extendedProps.wall) return;
                info.el.setAttribute('data-tip-id', info.event.id);
                info.el.removeAttribute('title');
            },
            dateClick: function (info) {
                // Nueva cita en un modal, con el día (y la hora, en la vista semanal) ya puestos.
                newAppointment(info.dateStr.slice(0, 10), info.dateStr.length > 10 ? info.dateStr.slice(11, 16) : '', person.value);
            },
            // En el mes, el número del día abre la vista «Día» del equipo.
            navLinks: true,
            navLinkDayClick: function (date) { calendar.changeView('teamDay', date); },
            eventClick: function (info) {
                if (info.event.url) {
                    info.jsEvent.preventDefault();
                    window.location = info.event.url;
                }
            }
        });
        calendar.render();
        document.addEventListener('appointment:saved', function () { calendar.refetchEvents(); });

        // Tooltip: al pasar el mouse por una cita (Mes, Semana y Día) muestra su detalle.
        var tip = document.createElement('div');
        tip.className = 'cal-tip';
        tip.setAttribute('role', 'tooltip');
        document.body.appendChild(tip);
        var tipFor = null, tipTimer = null;
        function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
        function tipHtml(e) {
            var p = e.extendedProps, t = p.tip || {}, w = p.wall || {};
            var row = function (icon, text) { return text ? '<div class="cal-tip-row"><i class="bi ' + icon + '"></i><span>' + esc(text) + '</span></div>' : ''; };
            var pay = p.paid ? '<span class="cal-tip-pay is-paid">✔ Cobrada</span>' : (p.unpaid ? '<span class="cal-tip-pay is-unpaid">Sin cobrar</span>' : '');
            return '<div class="cal-tip-head" style="border-color:' + esc(e.backgroundColor || '#A85585') + '">'
                + '<div class="cal-tip-client">' + esc(p.client) + '</div>'
                + '<div class="cal-tip-status"><span class="cal-tip-dot" style="background:' + esc(e.backgroundColor || '#6b7280') + '"></span>' + esc(p.status_label) + pay + '</div></div>'
                + row('bi-clock', (w.from || '') + (w.to ? ' – ' + w.to : ''))
                + row('bi-scissors', p.service)
                + row('bi-person-badge', t.specialist)
                + row('bi-telephone', t.phone)
                + row('bi-cash-coin', t.price)
                + row('bi-shop', t.branch)
                + (p.outside ? row('bi-exclamation-triangle', 'Fuera del horario del profesional') : '')
                + (t.notes ? '<div class="cal-tip-notes">' + esc(t.notes) + '</div>' : '');
        }
        function placeTip(target) {
            var r = target.getBoundingClientRect(), tw = tip.offsetWidth, th = tip.offsetHeight, gap = 8;
            var vw = window.innerWidth, vh = window.innerHeight, left, top;
            if (r.right + gap + tw <= vw - 8) { left = r.right + gap; top = r.top; }          // a la derecha
            else if (r.left - gap - tw >= 8) { left = r.left - gap - tw; top = r.top; }       // a la izquierda
            else {                                                                           // abajo o arriba
                left = Math.min(Math.max(8, r.left), vw - tw - 8);
                top = r.bottom + gap + th <= vh - 8 ? r.bottom + gap : r.top - gap - th;
            }
            tip.style.left = left + 'px';
            tip.style.top = Math.min(Math.max(8, top), vh - th - 8) + 'px';
        }
        function hideTip() { clearTimeout(tipTimer); tipFor = null; tip.classList.remove('show'); }
        el.addEventListener('mouseover', function (ev) {
            var target = ev.target.closest('[data-tip-id]');
            if (!target || target === tipFor) return;
            var e = calendar.getEventById(target.getAttribute('data-tip-id'));
            if (!e) return;
            clearTimeout(tipTimer);
            tipFor = target;
            tipTimer = setTimeout(function () {
                if (tipFor !== target) return;
                tip.innerHTML = tipHtml(e);
                tip.classList.add('show');
                placeTip(target);
            }, 150);
        });
        el.addEventListener('mouseout', function (ev) {
            if (!tipFor) return;
            var to = ev.relatedTarget;
            if (to && tipFor.contains(to)) return;
            hideTip();
        });
        window.addEventListener('scroll', hideTip, true);
        el.addEventListener('mousedown', hideTip);

        function onPerson() {
            document.getElementById('cal-schedule-legend').classList.toggle('d-none', !person.value);
            try { localStorage.setItem('calPerson', person.value); } catch (e) {}
            calendar.refetchEvents();
        }
        person.addEventListener('change', function () {
            onPerson();
            team.refresh();
            // Con un profesional elegido, la vista semanal muestra mejor su horario.
            if (person.value && calendar.view.type === 'dayGridMonth') calendar.changeView('timeGridWeek');
        });
        document.getElementById('cal-schedule-legend').classList.toggle('d-none', !person.value);
    });
</script>
@endpush

@push('styles')
<style>
    /* Vista «Día» por profesional (public/js/team-day.js) */
    .gtd-scroll { overflow: auto; max-height: 75vh; border: 1px solid #e9e4ea; border-radius: .75rem; background: #fff; }
    .gtd-grid { min-width: calc(64px + var(--gtd-cols, 1) * 170px); }
    .gtd-head { display: grid; grid-template-columns: 64px repeat(var(--gtd-cols, 1), minmax(170px, 1fr)); position: sticky; top: 0; z-index: 4; background: #fff; border-bottom: 1px solid #e9e4ea; }
    .gtd-corner { position: sticky; left: 0; background: #fff; z-index: 5; border-right: 1px solid #f0ecf1; }
    .gtd-colhead { display: grid; grid-template-columns: auto 1fr; column-gap: .45rem; align-items: center; padding: .6rem .75rem; border-left: 1px solid #f0ecf1; min-width: 0; }
    .gtd-dot { width: 10px; height: 10px; border-radius: 50%; grid-row: span 2; }
    .gtd-name { font-weight: 700; font-size: .82rem; text-transform: uppercase; letter-spacing: .02em; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; color: #1f2937; }
    .gtd-sub { font-size: .72rem; color: #6b7280; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .gtd-off-tag { color: #b45309; }
    .gtd-body { position: relative; display: grid; grid-template-columns: 64px repeat(var(--gtd-cols, 1), minmax(170px, 1fr));
        background-image: linear-gradient(to bottom, #efe9f0 1px, transparent 1px); }
    .gtd-times { position: sticky; left: 0; z-index: 3; background: #fff; border-right: 1px solid #f0ecf1; }
    .gtd-time { position: absolute; right: 8px; transform: translateY(-50%); font-size: .7rem; color: #9ca3af; background: #fff; padding: 0 2px; }
    .gtd-time:first-child { transform: none; }
    .gtd-col { position: relative; border-left: 1px solid #f0ecf1; background: rgba(243, 244, 246, .75); cursor: pointer; }
    .gtd-col.is-open { background: transparent; }
    .gtd-col.is-off { background: repeating-linear-gradient(135deg, rgba(243,244,246,.9), rgba(243,244,246,.9) 8px, rgba(229,231,235,.9) 8px, rgba(229,231,235,.9) 16px); cursor: default; }
    .gtd-block { position: absolute; left: 0; right: 0; background: #fff; border-top: 2px solid #10b98155; }
    .gtd-block.is-special { border-top-color: #f59e0b88; background: #fffbeb; }
    .gtd-event { position: absolute; z-index: 2; display: flex; flex-direction: column; overflow: hidden; padding: 3px 7px; border-radius: 8px; border-left: 4px solid; text-decoration: none; color: #1f2937; font-size: .75rem; line-height: 1.25; box-shadow: 0 1px 2px rgba(0,0,0,.06); transition: box-shadow .15s, transform .15s; }
    .gtd-event:hover { box-shadow: 0 4px 12px rgba(0,0,0,.12); transform: translateY(-1px); z-index: 3; color: #111827; }
    .gtd-ev-time { font-weight: 600; font-size: .7rem; color: #4b5563; }
    .gtd-ev-client { font-weight: 700; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .gtd-ev-service { color: #4b5563; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .gtd-event.is-short { flex-direction: row; gap: .35rem; align-items: center; }
    .gtd-event.is-short .gtd-ev-service { display: none; }
    .gtd-ghost { position: absolute; left: 4px; right: 4px; height: 32px; border: 1px dashed #A85585; border-radius: 8px; color: #A85585; font-size: .72rem; font-weight: 600; padding: 2px 8px; background: rgba(168,85,133,.06); display: none; pointer-events: none; z-index: 1; }
    .gtd-ghost.show { display: block; }
    .gtd-now { position: absolute; left: 64px; right: 0; height: 2px; background: #ef4444; z-index: 3; pointer-events: none; }
    .gtd-now::before { content: ''; position: absolute; left: -5px; top: -4px; width: 10px; height: 10px; border-radius: 50%; background: #ef4444; }
    .gtd-pay { font-size: .64rem; font-weight: 700; padding: 0 5px; border-radius: 6px; margin-left: 3px; }
    .gtd-pay.is-paid { background: #d1fae5; color: #047857; }
    .gtd-pay.is-unpaid { background: #fef3c7; color: #b45309; }
    .gtd-empty { padding: 2rem; text-align: center; color: #6b7280; }
    .fc .gl-team-day { overflow: visible; }

    /* Tooltip de cita */
    .cal-tip { position: fixed; z-index: 1080; width: 260px; max-width: calc(100vw - 16px); background: #fff; color: #1f2937; border-radius: .6rem;
        box-shadow: 0 10px 30px rgba(0,0,0,.18); border: 1px solid #ece6ee; padding: .6rem .75rem; font-size: .8rem; line-height: 1.35;
        pointer-events: none; opacity: 0; visibility: hidden; transition: opacity .12s; }
    .cal-tip.show { opacity: 1; visibility: visible; }
    .cal-tip-head { border-left: 4px solid; padding-left: .5rem; margin-bottom: .45rem; }
    .cal-tip-client { font-weight: 700; font-size: .88rem; }
    .cal-tip-status { display: flex; align-items: center; gap: .35rem; flex-wrap: wrap; color: #4b5563; font-size: .74rem; }
    .cal-tip-dot { width: 8px; height: 8px; border-radius: 50%; display: inline-block; }
    .cal-tip-pay { font-size: .66rem; font-weight: 700; padding: 0 5px; border-radius: 6px; }
    .cal-tip-pay.is-paid { background: #d1fae5; color: #047857; }
    .cal-tip-pay.is-unpaid { background: #fef3c7; color: #b45309; }
    .cal-tip-row { display: flex; gap: .45rem; align-items: baseline; padding: 1px 0; }
    .cal-tip-row i { color: #A85585; width: 14px; flex: none; }
    .cal-tip-notes { margin-top: .4rem; padding: .35rem .5rem; background: #faf7fb; border-radius: .4rem; color: #4b5563; font-style: italic; white-space: pre-line; }

    /* Día de hoy: borde remarcado (vistas Mes y Semana) */
    .fc .fc-daygrid-day.fc-day-today { box-shadow: inset 0 0 0 2px #A85585; }
    .fc .fc-timegrid-col.fc-day-today { box-shadow: inset 2px 0 0 #A85585, inset -2px 0 0 #A85585; }
</style>
@endpush
@endif
