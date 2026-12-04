{{-- Aviso del día: monedas adicionales sin tipo de cambio de hoy. Solo en salones multimoneda. --}}
@php
    $erCompany = auth()->user()?->getCurrentCompany();
    $erMissing = $erCompany ? app(\App\Services\ExchangeRates::class)->missing($erCompany->id) : [];
    $erCanEdit = $erCompany && (auth()->user()->is_super_admin || auth()->user()->hasPermissionInCompany('exchange_rates.edit', $erCompany));
@endphp
@if($erMissing)
    <div class="alert alert-warning d-flex align-items-center justify-content-between flex-wrap gap-2 mb-3">
        <div>
            <i class="bi bi-currency-exchange"></i>
            <strong>Confirma el tipo de cambio de hoy</strong> ({{ implode(', ', $erMissing) }}).
            <span class="small">Sin él no se puede cobrar en esa moneda.</span>
        </div>
        @if($erCanEdit)
            <a href="{{ route('exchange-rates.index') }}" class="btn btn-sm btn-warning">Cargar el de hoy</a>
        @else
            <span class="small text-muted">Pídeselo a quien carga los tipos de cambio.</span>
        @endif
    </div>
@endif
