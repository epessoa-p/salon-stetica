{{-- Contenido del modal «Nueva cita» (lo carga GlAppointment.open por AJAX). --}}
<form action="{{ route('appointments.store') }}" method="POST" novalidate
      data-availability-url="{{ route('appointments.availability') }}">
    @csrf
    <div class="modal-body">
        <div class="alert alert-danger py-2 small" data-form-errors hidden></div>
        @include('scheduling.appointments._fields', ['appointment' => null])
    </div>
    <div class="modal-footer">
        <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Cancelar</button>
        <button type="submit" class="btn btn-primary px-4"><i class="bi bi-save"></i> Crear cita</button>
    </div>
</form>
