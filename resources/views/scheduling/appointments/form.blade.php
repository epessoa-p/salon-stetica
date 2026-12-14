<div class="container-fluid" style="max-width: 820px;">
    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
        <div>
            <h1 class="mb-1">{{ $appointment ? 'Editar cita' : 'Nueva cita' }}</h1>
            <p class="text-muted mb-0">Programa una cita para un cliente.</p>
        </div>
        <a href="{{ route('appointments.index') }}" class="btn btn-outline-secondary"><i class="bi bi-arrow-left"></i> Volver</a>
    </div>

    @php $generalErrors = collect($errors->getMessages())->except('outside_schedule')->flatten(); @endphp
    @if($generalErrors->isNotEmpty())
        <div class="alert alert-danger"><ul class="mb-0 ps-3">@foreach($generalErrors as $e)<li>{{ $e }}</li>@endforeach</ul></div>
    @endif

    @if($appointment)
        @php($appointment->loadMissing('sale'))
        <div class="card border-0 shadow-sm mb-3">
            <div class="card-body py-3 d-flex align-items-center gap-3 flex-wrap">
                <span class="badge {{ $appointment->statusBadge() }} fs-6">{{ $appointment->statusLabel() }}</span>
                <span class="text-muted small flex-grow-1">
                    @if($appointment->sale_id)
                        Atendida y cobrada.
                    @elseif($appointment->canAttend())
                        ¿Llegó el cliente? Pulsa <strong>Atender</strong>; al terminar, <strong>Cobrar</strong>.
                    @elseif($appointment->canCharge())
                        <span class="appt-unpaid"><i class="bi bi-exclamation-circle"></i> Sin cobrar.</span> Al cobrar queda completada y ligada a la venta.
                    @else
                        Esta cita no se cobra.
                    @endif
                </span>
                @include('scheduling.appointments._flow', ['appt' => $appointment, 'size' => 'md'])
            </div>
        </div>
    @endif

    <form action="{{ $action }}" method="POST" id="appointment-form"
          data-availability-url="{{ route('appointments.availability') }}" data-ignore="{{ $appointment?->id }}">
        @csrf
        @if($method !== 'POST') @method($method) @endif

        <div class="card border-0 shadow-sm mb-4">
            <div class="card-body p-4">
                @include('scheduling.appointments._fields')
            </div>
        </div>

        <div class="d-flex gap-2">
            <button class="btn btn-primary px-4" type="submit"><i class="bi bi-save"></i> {{ $appointment ? 'Guardar cambios' : 'Crear cita' }}</button>
            <a href="{{ route('appointments.index') }}" class="btn btn-light border">Cancelar</a>
        </div>
    </form>
</div>

@push('scripts')
<script src="{{ asset('js/appointment-form.js') }}?v={{ @filemtime(public_path('js/appointment-form.js')) }}"></script>
<script>GlAppointment.init(document.getElementById('appointment-form'));</script>
@endpush
