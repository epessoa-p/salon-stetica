{{-- Recordatorio de la regla de redondeo bajo un campo de monto (solo si no es «con centavos»). --}}
@php($stepSetting = \App\Models\CompanySetting::current())
@if($stepSetting->amountStep() > 0.01)
    <div class="form-text"><i class="bi bi-123"></i> {{ $stepSetting->stepHint() }}</div>
@endif
