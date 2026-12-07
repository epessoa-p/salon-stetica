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
