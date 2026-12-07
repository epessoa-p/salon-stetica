{{--
    Modal «Nueva cita». Se abre con cualquier enlace data-appointment-modal o con
    GlAppointment.open({date, time, personal_id}). Al guardar: evento «appointment:saved».
--}}
<div class="modal fade" id="appointmentModal" tabindex="-1" aria-labelledby="appointmentModalLabel" aria-hidden="true"
     data-url="{{ route('appointments.create') }}">
    <div class="modal-dialog modal-lg">
        <div class="modal-content appt-modal">
            <div class="modal-header">
                <h5 class="modal-title" id="appointmentModalLabel"><i class="bi bi-calendar-plus"></i> Nueva cita</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body-slot"></div>
        </div>
    </div>
</div>

@push('styles')
<style>
    .appt-modal { border: 0; border-left: 4px solid #A85585; border-radius: .75rem; }
    .appt-modal .modal-header { border-bottom-color: #f1e4ec; }
</style>
@endpush
@push('scripts')
<script src="{{ asset('js/appointment-form.js') }}?v={{ @filemtime(public_path('js/appointment-form.js')) }}"></script>
@endpush
