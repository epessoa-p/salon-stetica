@extends(auth()->check() ? 'layouts.app' : 'errors.guest')

@section('title', 'Acceso Denegado')

@php
    // Enlace firmado vencido o alterado (p. ej. el Excel pedido desde la app).
    $badLink = isset($exception) && $exception instanceof \Illuminate\Routing\Exceptions\InvalidSignatureException;
@endphp

@section('page')
<div class="container-fluid">
    <div class="d-flex align-items-center justify-content-center px-3" style="min-height: 60vh;">
        <div class="text-center">
            <h1 class="display-4 text-danger"><i class="bi bi-shield-exclamation"></i></h1>
            @if($badLink)
                <h2 class="mb-3">El enlace venció</h2>
                <p class="text-muted mb-4">Los enlaces de descarga duran unos minutos. Vuelve a pedir el Excel desde la app.</p>
            @else
                <h2 class="mb-3">Acceso Denegado</h2>
                <p class="text-muted mb-4">No tienes permisos para acceder a esta sección.</p>
            @endif
            @auth
                <a href="{{ route('dashboard') }}" class="btn btn-primary">
                    <i class="bi bi-arrow-left"></i> Volver al Dashboard
                </a>
            @endauth
        </div>
    </div>
</div>
@endsection
