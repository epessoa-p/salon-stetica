{{--
    Campos de la cita: los usan la página (crear/editar) y el modal «Nueva cita».
    Recibe $appointment, $services, $specialists, $branches, $statuses, $canQuickClient,
    $prefillDate, $prefillTime y $prefillBranch (opcionales).
--}}
@php
    $startValue = old('starts_at');
    if (!$startValue) {
        if ($appointment) {
            $startValue = $appointment->starts_at->format('Y-m-d\TH:i');
        } elseif (!empty($prefillDate)) {
            $startValue = $prefillDate . 'T' . (!empty($prefillTime) ? substr($prefillTime, 0, 5) : '09:00');
        }
    }
    $durationValue = old('duration_minutes', $appointment && $appointment->starts_at && $appointment->ends_at
        ? $appointment->starts_at->diffInMinutes($appointment->ends_at)
        : null);
    $clientId = old('client_id', $appointment?->client_id);
    $selectedClient = $clientId ? \App\Models\Client::find($clientId) : null;
    $canQuickClient = $canQuickClient ?? false;
@endphp

<div class="row g-3">
    <div class="col-md-6">
        <div class="d-flex justify-content-between align-items-baseline">
            <label class="form-label" for="client_id">Cliente <span class="text-danger">*</span></label>
            @if($canQuickClient)
                <a href="#" class="gl-quick-link" data-quick-open="#qc-client" data-for="#client_id"><i class="bi bi-person-plus"></i> Nuevo cliente</a>
            @endif
        </div>
        <select name="client_id" id="client_id" class="form-select @error('client_id') is-invalid @enderror" required
                data-search data-search-url="{{ route('appointments.clients-lookup') }}" @if($canQuickClient) data-quick="#qc-client" @endif>
            <option value="">Buscar por nombre, teléfono o CI…</option>
            @if($selectedClient)
                <option value="{{ $selectedClient->id }}" selected>{{ $selectedClient->full_name }}</option>
            @endif
        </select>
        @if($canQuickClient)
            @include('components.quick_client', ['for' => '#client_id'])
        @endif
    </div>

    <div class="col-md-6">
        <label class="form-label" for="service_id">Servicio</label>
        <select name="service_id" id="service_id" class="form-select" data-search>
            <option value="" data-price="" data-duration="">Sin servicio</option>
            @foreach($services as $service)
                <option value="{{ $service->id }}"
                        data-price="{{ $service->price }}"
                        data-duration="{{ $service->duration_minutes }}"
                        {{ (string) old('service_id', $appointment?->service_id) === (string) $service->id ? 'selected' : '' }}>
                    {{ $service->name }} ({{ number_format($service->price, 2) }})
                </option>
            @endforeach
        </select>
    </div>

    <div class="col-md-6">
        <label class="form-label" for="personal_id">Especialista</label>
        <select name="personal_id" id="personal_id" class="form-select" data-search>
            <option value="">Sin asignar</option>
            @foreach($specialists as $sp)
                <option value="{{ $sp->id }}" data-branch="{{ $sp->branch_id }}" {{ (string) old('personal_id', $appointment?->personal_id ?? request('personal_id')) === (string) $sp->id ? 'selected' : '' }}>{{ $sp->full_name }}</option>
            @endforeach
        </select>
    </div>

    <div class="col-md-6">
        <label class="form-label" for="branch_id">Sucursal</label>
        <select name="branch_id" id="branch_id" class="form-select">
            <option value="">Sin sucursal</option>
            @foreach($branches as $branch)
                <option value="{{ $branch->id }}" {{ (string) old('branch_id', $appointment?->branch_id ?? ($prefillBranch ?? null)) === (string) $branch->id ? 'selected' : '' }}>{{ $branch->name }}</option>
            @endforeach
        </select>
    </div>

    <div class="col-md-5">
        <label class="form-label" for="starts_at">Fecha y hora <span class="text-danger">*</span></label>
        <input type="datetime-local" name="starts_at" id="starts_at" class="form-control no-uppercase" value="{{ $startValue }}" required>
    </div>
    <div class="col-md-3">
        <label class="form-label" for="duration_minutes">Duración (min)</label>
        <input type="number" min="0" name="duration_minutes" id="duration_minutes" class="form-control no-uppercase" value="{{ $durationValue }}" placeholder="30">
    </div>
    <div class="col-md-4">
        <label class="form-label" for="price">Precio</label>
        <input type="number" step="0.01" min="0" name="price" id="price" class="form-control no-uppercase" value="{{ old('price', $appointment?->price) }}">
    </div>

    <div class="col-12">
        <div id="availability" class="d-none small rounded-3 border p-2"></div>
        <div data-outside-box>
            @error('outside_schedule')
                <div class="alert alert-warning mt-2 mb-0 py-2">
                    <div><i class="bi bi-exclamation-triangle-fill"></i> {{ $message }}</div>
                    <div class="form-check mt-1">
                        <input class="form-check-input" type="checkbox" name="force_outside" value="1" id="force_outside">
                        <label class="form-check-label fw-semibold" for="force_outside">Agendar de todos modos</label>
                    </div>
                </div>
            @enderror
        </div>
    </div>

    <div class="col-md-6">
        <label class="form-label">Estado</label>
        <select name="status" class="form-select">
            @foreach($statuses as $key => $meta)
                <option value="{{ $key }}" {{ old('status', $appointment?->status ?? 'pendiente') === $key ? 'selected' : '' }}>{{ $meta[0] }}</option>
            @endforeach
        </select>
    </div>
    <div class="col-12">
        <label class="form-label">Notas</label>
        <textarea name="notes" rows="2" class="form-control">{{ old('notes', $appointment?->notes) }}</textarea>
    </div>
</div>
