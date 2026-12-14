{{--
    Paso siguiente de una cita: Atender → Cobrar → Cobrada.
    $appt (Appointment, con «sale» cargada), $size ('sm' en tablas), $labels (false: solo íconos).
--}}
@php
    $size = $size ?? 'sm';
    $labels = $labels ?? true;
    $me = auth()->user();
    $co = $me->getCurrentCompany();
    $canEdit = $me->hasPermissionInCompany('appointments.edit', $co);
    $canSell = $me->hasPermissionInCompany('sales.create', $co);
    $canSeeSale = $me->hasPermissionInCompany('sales.view', $co);
@endphp
@if($appt->sale_id)
    @if($canSeeSale && $appt->sale)
        <a href="{{ route('sales.show', $appt->sale_id) }}" class="btn btn-{{ $size }} btn-outline-success" title="Cobrada en la venta {{ $appt->sale->sale_number }}">
            <i class="bi bi-check2-circle"></i>@if($labels) Cobrada · {{ $appt->sale->sale_number }}@endif
        </a>
    @else
        <span class="appt-paid small"><i class="bi bi-check2-circle"></i>@if($labels) Cobrada @endif</span>
    @endif
@elseif($appt->canAttend() && $canEdit)
    <form action="{{ route('appointments.status', $appt) }}" method="POST" class="d-inline">
        @csrf
        <input type="hidden" name="status" value="en_atencion">
        <button type="submit" class="btn btn-{{ $size }} btn-attend" title="Llegó el cliente: empezar a atender">
            <i class="bi bi-person-check"></i>@if($labels) Atender @endif
        </button>
    </form>
@elseif($appt->canCharge() && $canSell)
    <a href="{{ route('sales.pos', ['appointment' => $appt->id]) }}" class="btn btn-{{ $size }} btn-success" title="Cobrar en el Punto de Venta">
        <i class="bi bi-cash-coin"></i>@if($labels) Cobrar @endif
    </a>
@endif
