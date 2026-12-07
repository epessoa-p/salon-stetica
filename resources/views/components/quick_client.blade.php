{{--
    Alta rápida de cliente (nombre, teléfono y documento) debajo de un select de clientes.
    Se guarda por AJAX en clients.store y el cliente queda elegido. $for = selector del select.
--}}
<div class="gl-quick" id="qc-client" data-quick-box data-url="{{ route('clients.store') }}" data-label="cliente" data-for="{{ $for ?? '#client_id' }}" hidden>
    <div class="gl-quick-title"><i class="bi bi-person-plus"></i> Nuevo cliente</div>
    <div class="row g-2">
        <div class="col-12">
            <input type="text" class="form-control form-control-sm" data-name="full_name" data-prefill placeholder="Nombre completo *" autocomplete="off">
        </div>
        <div class="col-sm-6">
            <input type="tel" class="form-control form-control-sm no-uppercase" data-name="phone" placeholder="Teléfono / WhatsApp" autocomplete="off">
        </div>
        <div class="col-sm-6">
            <input type="text" class="form-control form-control-sm" data-name="id_number" placeholder="CI / documento" autocomplete="off">
        </div>
    </div>
    <input type="hidden" data-name="_token" value="{{ csrf_token() }}">
    <input type="hidden" data-name="company_id" value="{{ auth()->user()->getCurrentCompany()?->id }}">
    <input type="hidden" data-name="source" value="Agenda">
    <div class="small text-danger mt-2" data-quick-error hidden></div>
    <div class="d-flex gap-2 mt-2">
        <button type="button" class="btn btn-primary btn-sm" data-quick-save><i class="bi bi-check-lg"></i> Guardar y elegir</button>
        <button type="button" class="btn btn-light border btn-sm" data-quick-cancel>Cancelar</button>
    </div>
    <div class="small text-muted mt-1">Los demás datos se completan después en su ficha.</div>
</div>
