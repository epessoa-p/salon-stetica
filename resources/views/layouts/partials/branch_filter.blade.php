{{--
    Fichas «Sucursal» (Reportes, Panel, Agenda). Solo con más de una sucursal.
    Recibe:
      $branches  BranchFilter::options()
      $branchId  la elegida (null = todas)
      $keep      parámetros que se conservan al cambiar (por defecto, los de la página)
      $note      aviso opcional debajo (lo que sigue siendo de todo el salón)
    «Todas» manda branch=0 para olvidar la elegida (se recuerda en la sesión).
--}}
@if(!empty($branches))
    @php
        $keep = $keep ?? request()->except(['branch', 'page']);
        $branchLink = fn ($id) => url()->current() . '?' . http_build_query(array_filter(
            array_merge($keep, ['branch' => $id ?? 0]),
            fn ($v) => $v !== null && $v !== ''
        ));
        $current = collect($branches)->firstWhere('id', $branchId);
    @endphp
    @if(!empty($branches[0]['locked']))
    {{-- Sucursal fija (sin el permiso «Ver todas las sucursales»): solo la suya. --}}
    <div class="branch-filter d-flex flex-wrap align-items-center gap-2 mb-3 d-print-none">
        <span class="branch-filter-label"><i class="bi bi-shop"></i> Sucursal</span>
        <span class="btn btn-sm rounded-pill btn-primary disabled" title="Tu usuario solo ve esta sucursal">
            <i class="bi bi-lock-fill"></i> {{ $branches[0]['name'] }}
        </span>
        <span class="small text-muted">Tu usuario solo ve esta sucursal.</span>
    </div>
    @else
    <div class="branch-filter d-flex flex-wrap align-items-center gap-2 mb-3 d-print-none">
        <span class="branch-filter-label"><i class="bi bi-shop"></i> Sucursal</span>
        <a href="{{ $branchLink(null) }}" class="btn btn-sm rounded-pill {{ !$branchId ? 'btn-primary' : 'btn-outline-secondary' }}">
            <i class="bi bi-buildings"></i> Todas
        </a>
        @foreach($branches as $b)
            <a href="{{ $branchLink($b['id']) }}" class="btn btn-sm rounded-pill {{ $branchId === $b['id'] ? 'btn-primary' : 'btn-outline-secondary' }}"
               @unless($b['active']) title="Sucursal inactiva" @endunless>
                {{ $b['name'] }}@unless($b['active']) <span class="opacity-75">(inactiva)</span>@endunless
            </a>
        @endforeach
        @if(!empty($note) && $branchId)
            <span class="small text-muted ms-md-auto"><i class="bi bi-info-circle"></i> {{ $note }}</span>
        @endif
    </div>
    @endif
    @if($current)
        <p class="d-none d-print-block fw-semibold">Sucursal: {{ $current['name'] }}</p>
    @endif

    @once
        @push('styles')
        <style>
            .branch-filter { background: #fff; border-radius: 12px; padding: 10px 14px; box-shadow: 0 2px 8px rgba(0,0,0,0.05); }
            .branch-filter-label { font-size: .8rem; font-weight: 600; text-transform: uppercase; letter-spacing: .04em; color: #888; margin-right: 4px; }
        </style>
        @endpush
    @endonce
@endif
