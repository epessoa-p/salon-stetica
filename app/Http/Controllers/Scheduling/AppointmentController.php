<?php

namespace App\Http\Controllers\Scheduling;

use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\Branch;
use App\Models\Client;
use App\Models\CompanySetting;
use App\Models\Personal;
use App\Models\Service;
use App\Services\AppointmentService;
use App\Services\ScheduleService;
use App\Support\BranchFilter;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AppointmentController extends Controller
{
    public function __construct(
        protected ScheduleService $schedules,
        protected AppointmentService $appointments,
    ) {
    }

    /** Lista de citas con filtros por estado, fecha y cliente. */
    public function index(Request $request)
    {
        $companyId = $this->companyId();
        if (!$companyId) {
            return view('scheduling.appointments.index', ['appointments' => null, 'noCompany' => true, 'filters' => []]);
        }

        $status = $request->input('status');
        $date = $request->input('date');
        $search = trim((string) $request->input('q'));

        // Sucursal elegida (la misma del Panel y Reportes).
        $branchId = BranchFilter::current($request, $companyId);

        $query = Appointment::with(['client', 'service', 'specialist', 'branch', 'sale'])
            ->where('company_id', $companyId)
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
            ->orderBy('starts_at', 'desc');

        if ($status === 'sin_cobrar') {
            $query->unpaid();
        } elseif ($status && array_key_exists($status, Appointment::STATUSES)) {
            $query->where('status', $status);
        }
        if ($date) {
            $query->whereDate('starts_at', $date);
        }
        if ($search !== '') {
            $query->whereHas('client', fn ($q) => $q->where('full_name', 'like', "%{$search}%"));
        }

        return view('scheduling.appointments.index', [
            'appointments' => $query->paginate(15)->withQueryString(),
            'noCompany' => false,
            'filters' => compact('status', 'date', 'search'),
            // Atendidas sin cobrar en los últimos 7 días (aviso arriba de la lista).
            'unpaidCount' => Appointment::where('company_id', $companyId)->unpaid()
                ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
                ->where('starts_at', '>=', now()->subDays(7)->startOfDay())->count(),
            'branches' => BranchFilter::options($companyId),
            'branchId' => $branchId,
        ]);
    }

    /** Vista de calendario. */
    public function calendar(Request $request)
    {
        $companyId = $this->companyId();
        $branchId = $companyId ? BranchFilter::current($request, $companyId) : null;

        return view('scheduling.appointments.calendar', [
            'noCompany'   => !$companyId,
            // Con una sucursal elegida, su personal y el que no tiene sucursal.
            'specialists' => $companyId
                ? BranchFilter::staff(Personal::where('company_id', $companyId)->where('active', true), $branchId)->orderBy('full_name')->get(['id', 'full_name'])
                : collect(),
            'branches'    => $companyId ? BranchFilter::options($companyId) : [],
            'branchId'    => $branchId,
        ]);
    }

    /** Feed JSON de eventos para el calendario (rango start/end de FullCalendar). */
    public function events(Request $request)
    {
        $companyId = $this->companyId();
        if (!$companyId) {
            return response()->json([]);
        }

        $query = Appointment::with(['client', 'service', 'specialist'])->where('company_id', $companyId);
        if ($branchId = BranchFilter::current($request, $companyId)) {
            $query->where('branch_id', $branchId);
        }

        if ($request->filled('personal_id')) {
            $query->where('personal_id', $request->integer('personal_id'));
        }
        if ($request->filled('start')) {
            $query->where('starts_at', '>=', Carbon::parse($request->input('start')));
        }
        if ($request->filled('end')) {
            $query->where('starts_at', '<=', Carbon::parse($request->input('end')));
        }

        $settings = CompanySetting::current($companyId);
        $query->with('branch');
        $multiBranch = Branch::where('company_id', $companyId)->count() > 1;

        $events = $query->get()->map(fn (Appointment $a) => [
            'id' => $a->id,
            // Detalle para el tooltip al pasar el mouse.
            'tip' => [
                'specialist' => $a->specialist?->full_name,
                'phone' => $a->client?->phone,
                'price' => $a->price !== null ? $settings->money($a->price) : null,
                'notes' => $a->notes ? Str::limit($a->notes, 140) : null,
                'branch' => $multiBranch ? $a->branch?->name : null,
            ],
            // Para la vista «Día» por profesional: columna, hora de pared del salón y textos sueltos.
            'personal_id' => $a->personal_id,
            'wall' => ['date' => $a->starts_at->toDateString(), 'from' => $a->starts_at->format('H:i'), 'to' => optional($a->ends_at)->format('H:i')],
            'client' => $a->client?->full_name ?? 'Cliente',
            'service' => $a->service?->name ?? 'Servicio',
            'status_label' => $a->statusLabel(),
            'outside' => (bool) $a->outside_schedule,
            // Cobro: ligada a una venta, o atendida y aún sin cobrar.
            'paid' => (bool) $a->sale_id,
            'unpaid' => $a->isUnpaid(),
            'title' => ($a->sale_id ? '✔ ' : '') . ($a->outside_schedule ? '⚠ ' : '') . ($a->client?->full_name ?? 'Cliente') . ' · ' . ($a->service?->name ?? 'Servicio')
                . ($a->specialist ? ' · ' . $a->specialist->full_name : ''),
            'start' => $a->starts_at->toIso8601String(),
            'end' => optional($a->ends_at)->toIso8601String(),
            'color' => $a->statusColor(),
            'url' => route('appointments.edit', $a),
        ]);

        return response()->json($events);
    }

    public function create(Request $request)
    {
        if (!$this->companyId()) {
            return redirect()->route('appointments.index');
        }

        $data = array_merge($this->formData(), [
            'appointment' => null,
            'prefillDate' => $request->input('date'),
            'prefillTime' => $request->input('time'),
            // Con especialista elegido (desde el calendario), su sucursal; si no tiene, la del filtro.
            'prefillBranch' => ($request->filled('personal_id')
                    ? Personal::where('company_id', $this->companyId())->whereKey($request->integer('personal_id'))->value('branch_id')
                    : null)
                ?: BranchFilter::current($request, $this->companyId()),
        ]);

        // Modal de «Nueva cita» (Citas, Calendario): solo el formulario, sin el layout.
        if ($request->boolean('modal')) {
            return view('scheduling.appointments._modal_form', $data);
        }

        return view('scheduling.appointments.create', $data);
    }

    /**
     * Clientes para el buscador del formulario de cita: por nombre, teléfono o
     * documento. Sin texto, los primeros 30 por nombre.
     */
    public function clientLookup(Request $request)
    {
        $companyId = $this->companyId();
        if (!$companyId) {
            return response()->json([]);
        }
        $q = trim((string) $request->input('q'));

        return response()->json(Client::where('company_id', $companyId)->where('active', true)
            ->when($q !== '', fn ($w) => $w->where(fn ($s) => $s->where('full_name', 'like', "%{$q}%")
                ->orWhere('phone', 'like', "%{$q}%")->orWhere('id_number', 'like', "%{$q}%")))
            ->orderBy('full_name')->limit(30)->get(['id', 'full_name', 'phone', 'id_number'])
            ->map(fn ($c) => ['value' => (string) $c->id, 'text' => $c->full_name, 'sub' => self::clientSub($c)])->values());
    }

    /** «Tel. 7000000 · CI 123» para distinguir clientes con el mismo nombre. */
    public static function clientSub($c): string
    {
        return collect([$c->phone ? 'Tel. ' . $c->phone : null, $c->id_number ? 'CI ' . $c->id_number : null])->filter()->implode(' · ');
    }

    public function store(Request $request)
    {
        $companyId = $this->companyId();
        if (!$companyId) {
            return back()->withErrors(['error' => 'Debes operar dentro de una empresa para crear citas.']);
        }

        try {
            $validated = $this->appointments->prepare($this->validateData($request), $companyId, $request->boolean('force_outside'));
            $validated['company_id'] = $companyId;
            $validated['created_by'] = auth()->id();

            $appointment = Appointment::create($validated);

            if ($request->expectsJson()) {
                return response()->json(['id' => $appointment->id, 'message' => 'Cita registrada.'], 201);
            }

            return redirect()->route('appointments.index')->with('success', 'Cita registrada exitosamente.');
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            Log::error('Error al crear cita', ['message' => $e->getMessage()]);
            if ($request->expectsJson()) {
                return response()->json(['message' => 'No fue posible registrar la cita.'], 500);
            }
            return back()->withInput()->withErrors(['error' => 'No fue posible registrar la cita.']);
        }
    }

    public function edit(Appointment $appointment)
    {
        $this->authorizeAppointment($appointment);

        return view('scheduling.appointments.edit', array_merge($this->formData(), [
            'appointment' => $appointment,
            'prefillDate' => null,
        ]));
    }

    public function update(Request $request, Appointment $appointment)
    {
        $this->authorizeAppointment($appointment);

        try {
            $data = $this->validateData($request);
            $this->appointments->assertNotPaid($appointment, $data['status'] ?? null);
            $validated = $this->appointments->prepare($data, $appointment->company_id, $request->boolean('force_outside'), $appointment);

            $appointment->update($validated);

            return redirect()->route('appointments.index')->with('success', 'Cita actualizada exitosamente.');
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            Log::error('Error al actualizar cita', ['appointment_id' => $appointment->id, 'message' => $e->getMessage()]);
            return back()->withInput()->withErrors(['error' => 'No fue posible actualizar la cita.']);
        }
    }

    /** Cambio rápido de estado. */
    public function updateStatus(Request $request, Appointment $appointment)
    {
        $this->authorizeAppointment($appointment);

        $validated = $request->validate([
            'status' => ['required', 'in:' . implode(',', array_keys(Appointment::STATUSES))],
        ]);

        // Reactivar una cita cancelada vuelve a ocupar el horario: el servicio verifica que no choque.
        try {
            $this->appointments->changeStatus($appointment, $validated['status']);
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        return back()->with('success', $validated['status'] === 'en_atencion'
            ? 'Cita en atención. Cuando termine, pulsa «Cobrar» para cobrarla en el Punto de Venta.'
            : 'Estado de la cita actualizado.');
    }

    public function destroy(Appointment $appointment)
    {
        $this->authorizeAppointment($appointment);
        $appointment->delete();

        return redirect()->route('appointments.index')->with('success', 'Cita eliminada.');
    }

    // ---- Helpers ----

    protected function companyId(): ?int
    {
        return auth()->user()->getCurrentCompany()?->id;
    }

    protected function formData(): array
    {
        $companyId = $this->companyId();

        $user = auth()->user();
        $company = $user->getCurrentCompany();

        return [
            // Los clientes se buscan en el servidor (clientLookup): no se carga la lista entera.
            'canQuickClient' => $company && $user->hasPermissionInCompany('clients.create', $company)
                && ($user->is_super_admin || $company->planAllows('crm')),
            'services' => Service::where('company_id', $companyId)->where('active', true)->orderBy('name')->get(),
            'specialists' => Personal::where('company_id', $companyId)->where('active', true)->orderBy('full_name')->get(),
            'branches' => Branch::where('company_id', $companyId)->where('active', true)
                ->when(BranchFilter::locked($companyId), fn ($q, $b) => $q->whereKey($b))->orderBy('name')->get(),
            'statuses' => Appointment::STATUSES,
        ];
    }

    protected function validateData(Request $request): array
    {
        return $request->validate([
            'client_id'   => ['required', 'exists:clients,id'],
            'service_id'  => ['nullable', 'exists:services,id'],
            'personal_id' => ['nullable', 'exists:personals,id'],
            'branch_id'   => ['nullable', 'exists:branches,id'],
            'starts_at'   => ['required', 'date'],
            'duration_minutes' => ['nullable', 'integer', 'min:0', 'max:1440'],
            'price'       => ['nullable', 'numeric', 'min:0'],
            'status'      => ['nullable', 'in:' . implode(',', array_keys(Appointment::STATUSES))],
            'notes'       => ['nullable', 'string'],
            'force_outside' => ['nullable', 'boolean'],
        ]);
    }

    /** Horario y citas de un profesional en una fecha (para el formulario de cita). */
    public function availability(Request $request)
    {
        $companyId = $this->companyId();
        $personal = Personal::where('company_id', $companyId)->find($request->integer('personal_id'));
        if (!$personal || !$request->filled('date')) {
            return response()->json(null);
        }

        $date = Carbon::parse($request->input('date'));

        return response()->json($this->schedules->dayFor($personal->id, $date) + [
            'name' => $personal->full_name,
            'busy' => $this->schedules->busyOn($personal->id, $date, $request->integer('ignore') ?: null),
        ]);
    }

    /**
     * Horario de un profesional como eventos de fondo para el calendario:
     * bloques de trabajo y días libres.
     */
    public function scheduleEvents(Request $request)
    {
        $personal = Personal::where('company_id', $this->companyId())->find($request->integer('personal_id'));
        if (!$personal || !$request->filled(['start', 'end'])) {
            return response()->json([]);
        }

        $from = Carbon::parse($request->input('start'))->startOfDay();
        $to = Carbon::parse($request->input('end'))->subSecond()->startOfDay();
        $events = [];

        foreach ($this->schedules->rangeFor($personal->id, $from, $to) as $date => $day) {
            if ($day['off']) {
                $events[] = ['start' => $date, 'allDay' => true, 'display' => 'background', 'color' => '#9ca3af', 'title' => $day['off']];
                continue;
            }
            foreach ($day['blocks'] as $b) {
                $events[] = ['start' => "{$date}T{$b['start']}", 'end' => "{$date}T{$b['end']}", 'display' => 'background',
                             'color' => $day['special'] ? '#f59e0b' : '#10b981'];
            }
        }

        return response()->json($events);
    }

    /**
     * Vista «Día» del calendario: una columna por profesional con su horario de
     * ese día (bloques, libre o sin horario cargado). Las citas llegan por events().
     */
    public function teamDay(Request $request)
    {
        $companyId = $this->companyId();
        $date = rescue(fn () => Carbon::parse((string) $request->input('date'))->startOfDay(), null, false);
        if (!$companyId || !$date) {
            return response()->json(['specialists' => []]);
        }

        $branchId = BranchFilter::current($request, $companyId);
        $staff = BranchFilter::staff(Personal::where('company_id', $companyId)->where('active', true), $branchId)
            ->when($request->filled('personal_id'), fn ($q) => $q->whereKey($request->integer('personal_id')))
            ->orderBy('full_name')->get(['id', 'full_name']);

        return response()->json([
            'date' => $date->toDateString(),
            'specialists' => $staff->map(function (Personal $p) use ($date) {
                $day = $this->schedules->rangeFor($p->id, $date, $date->copy())[$date->toDateString()] ?? null;

                return [
                    'id' => $p->id,
                    'name' => $p->full_name,
                    'configured' => (bool) ($day['configured'] ?? false),
                    'off' => $day['off'] ?? null,
                    'special' => (bool) ($day['special'] ?? false),
                    'blocks' => $day['blocks'] ?? [],
                ];
            })->values(),
        ]);
    }

    protected function authorizeAppointment(Appointment $appointment): void
    {
        if ($appointment->company_id !== $this->companyId()) {
            abort(403);
        }
    }
}
