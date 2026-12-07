{{--
    Alta rápida de una categoría (solo el nombre) debajo de su select. Guarda por AJAX y la deja elegida.
    Parámetros: $id (de la caja), $url (ruta store), $for (selector del select),
    $label («categoría»), $companyFrom (selector del select de empresa, super admin) o $companyId.
--}}
<div class="gl-quick" id="{{ $id }}" data-quick-box data-url="{{ $url }}" data-label="{{ $label ?? 'categoría' }}" data-for="{{ $for }}"
     @if(!empty($companyFrom)) data-company-from="{{ $companyFrom }}" @endif hidden>
    <div class="gl-quick-title"><i class="bi bi-tag"></i> Nueva {{ $label ?? 'categoría' }}</div>
    <input type="text" class="form-control form-control-sm" data-name="name" data-prefill placeholder="Nombre *" autocomplete="off">
    <input type="hidden" data-name="_token" value="{{ csrf_token() }}">
    @if(empty($companyFrom))
        <input type="hidden" data-name="company_id" value="{{ $companyId ?? auth()->user()->getCurrentCompany()?->id }}">
    @endif
    <div class="small text-danger mt-2" data-quick-error hidden></div>
    <div class="d-flex gap-2 mt-2">
        <button type="button" class="btn btn-primary btn-sm" data-quick-save><i class="bi bi-check-lg"></i> Crear y elegir</button>
        <button type="button" class="btn btn-light border btn-sm" data-quick-cancel>Cancelar</button>
    </div>
</div>
