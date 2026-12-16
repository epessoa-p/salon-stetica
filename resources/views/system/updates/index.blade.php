@extends('layouts.app')

@section('title', 'Novedades')

@section('page')
<div class="container-fluid" style="max-width: 1150px;">
    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
        <div>
            <h1 class="mb-1"><i class="bi bi-megaphone"></i> Novedades</h1>
            <p class="text-muted mb-0">
                Lo que se anuncia a <strong>todas las empresas activas</strong> en la campanita y en el historial.
                Normalmente llegan con el script .sql de cada actualización; aquí puedes corregirlas, ocultarlas o escribir una nueva.
            </p>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('updates.history') }}" class="btn btn-outline-secondary"><i class="bi bi-eye"></i> Ver como usuario</a>
            <a href="{{ route('system-updates.create') }}" class="btn btn-primary"><i class="bi bi-plus-circle"></i> Nueva novedad</a>
        </div>
    </div>

    <div class="card border-0 shadow-sm">
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th class="ps-3">Novedad</th>
                        <th>Tipo</th>
                        <th>Desde</th>
                        <th>La ven</th>
                        <th class="text-center">Estado</th>
                        <th class="text-end pe-3"></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($updates as $u)
                        @php
                            $state = !$u->active ? ['Oculta', 'bg-secondary'] : ($u->published_at->isFuture() ? ['Programada', 'bg-info text-dark'] : ['Publicada', 'bg-success']);
                        @endphp
                        <tr class="{{ $u->active ? '' : 'opacity-50' }}">
                            <td class="ps-3">
                                <div class="fw-semibold">{{ $u->title }}</div>
                                <div class="small text-muted"><code>{{ $u->code }}</code></div>
                            </td>
                            <td><span class="badge {{ $u->kindBadge() }}"><i class="bi {{ $u->kindIcon() }}"></i> {{ $u->kindLabel() }}</span></td>
                            <td class="small">{{ $u->published_at->format('d/m/Y H:i') }}</td>
                            <td class="small">{{ $u->permission ? 'Con permiso ' . $u->permission : 'Todos' }}</td>
                            <td class="text-center"><span class="badge {{ $state[1] }}">{{ $state[0] }}</span></td>
                            <td class="text-end pe-3 text-nowrap">
                                <a href="{{ route('system-updates.edit', $u) }}" class="btn btn-sm btn-outline-primary" title="Editar"><i class="bi bi-pencil"></i></a>
                                <form action="{{ route('system-updates.destroy', $u) }}" method="POST" class="d-inline"
                                      onsubmit="return confirm('¿Eliminar esta novedad? Si solo quieres que no se vea, ocúltala.');">
                                    @csrf @method('DELETE')
                                    <button class="btn btn-sm btn-outline-danger" title="Eliminar"><i class="bi bi-trash"></i></button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-center text-muted py-5">Todavía no hay novedades.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
    <div class="mt-3">{{ $updates->links() }}</div>
</div>
@endsection
