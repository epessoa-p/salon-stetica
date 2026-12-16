{{-- Botón que abre el modal «Cambiar periodo». Recibe $payment, $subscription y opcionales $payments, $label, $class. --}}
<button type="button" class="{{ $class ?? 'btn btn-sm btn-outline-primary' }}" title="Cambiar periodo"
        data-bs-toggle="modal" data-bs-target="#payment-period" data-test="period-btn-{{ $payment->id }}"
        @foreach($payment->periodData($subscription, $payments ?? null) as $k => $v) data-{{ $k }}="{{ $v }}" @endforeach>
    <i class="bi bi-calendar-range"></i>@isset($label) {{ $label }}@endisset
</button>
