{{--
    Filtro «Sucursal» de los reportes. Recibe $branches, $branchId, $byBranch y $type.
    En los reportes que no se separan muestra un aviso (Inventario usa sus almacenes).
--}}
@if(!empty($branches))
    @if($byBranch)
        @include('layouts.partials.branch_filter', ['keep' => array_merge(request()->except(['branch', 'page']), ['type' => $type])])
    @elseif($type === 'finanzas')
        <p class="small text-muted mb-3"><i class="bi bi-buildings"></i> Resultados y movimientos son de todo el salón. «Cierres» se puede ver por sucursal.</p>
    @elseif($type !== 'inventario')
        <p class="small text-muted mb-3"><i class="bi bi-buildings"></i> Este reporte es de todo el salón: no se separa por sucursal.</p>
    @endif
@endif
