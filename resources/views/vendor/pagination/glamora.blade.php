{{-- Paginación de Glamora: en español, Bootstrap 5, sin íconos gigantes. --}}
@if ($paginator->hasPages())
    <nav class="gl-pager" aria-label="Paginación">
        <div class="gl-pager-info">
            Mostrando <strong>{{ $paginator->firstItem() }}–{{ $paginator->lastItem() }}</strong>
            de <strong>{{ $paginator->total() }}</strong>
        </div>
        <ul class="gl-pager-list">
            @if ($paginator->onFirstPage())
                <li><span class="gl-pg is-disabled" aria-disabled="true"><i class="bi bi-chevron-left"></i><span class="gl-pg-text"> Anterior</span></span></li>
            @else
                <li><a class="gl-pg" href="{{ $paginator->previousPageUrl() }}" rel="prev"><i class="bi bi-chevron-left"></i><span class="gl-pg-text"> Anterior</span></a></li>
            @endif

            @foreach ($elements as $element)
                @if (is_string($element))
                    <li><span class="gl-pg is-dots">{{ $element }}</span></li>
                @endif
                @if (is_array($element))
                    @foreach ($element as $page => $url)
                        @if ($page == $paginator->currentPage())
                            <li><span class="gl-pg is-active" aria-current="page">{{ $page }}</span></li>
                        @else
                            <li><a class="gl-pg" href="{{ $url }}">{{ $page }}</a></li>
                        @endif
                    @endforeach
                @endif
            @endforeach

            @if ($paginator->hasMorePages())
                <li><a class="gl-pg" href="{{ $paginator->nextPageUrl() }}" rel="next"><span class="gl-pg-text">Siguiente </span><i class="bi bi-chevron-right"></i></a></li>
            @else
                <li><span class="gl-pg is-disabled" aria-disabled="true"><span class="gl-pg-text">Siguiente </span><i class="bi bi-chevron-right"></i></span></li>
            @endif
        </ul>
    </nav>
    @include('vendor.pagination._styles')
@endif
