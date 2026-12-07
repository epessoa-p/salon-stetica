{{-- Paginación simple de Glamora (sin total): solo Anterior / Siguiente. --}}
@if ($paginator->hasPages())
    <nav class="gl-pager" aria-label="Paginación">
        <div class="gl-pager-info">Página <strong>{{ $paginator->currentPage() }}</strong></div>
        <ul class="gl-pager-list">
            @if ($paginator->onFirstPage())
                <li><span class="gl-pg is-disabled" aria-disabled="true"><i class="bi bi-chevron-left"></i> Anterior</span></li>
            @else
                <li><a class="gl-pg" href="{{ $paginator->previousPageUrl() }}" rel="prev"><i class="bi bi-chevron-left"></i> Anterior</a></li>
            @endif
            @if ($paginator->hasMorePages())
                <li><a class="gl-pg" href="{{ $paginator->nextPageUrl() }}" rel="next">Siguiente <i class="bi bi-chevron-right"></i></a></li>
            @else
                <li><span class="gl-pg is-disabled" aria-disabled="true">Siguiente <i class="bi bi-chevron-right"></i></span></li>
            @endif
        </ul>
    </nav>
    @include('vendor.pagination._styles')
@endif
