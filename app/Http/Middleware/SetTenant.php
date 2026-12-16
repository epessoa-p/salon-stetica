<?php

namespace App\Http\Middleware;

use App\Support\Tenancy;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Fija la empresa activa (Tenancy) desde la sesión.
 * Super admin ⇒ null (sin filtro, ve todas las empresas).
 */
class SetTenant
{
    public function handle(Request $request, Closure $next): Response
    {
        $tenancy = app(Tenancy::class);

        if (auth()->check()) {
            $user = auth()->user();
            $companyId = $user->is_super_admin ? null : $user->getCurrentCompany()?->id;
            $tenancy->set($companyId);
            // Último uso del salón (para Plataforma › Empresas). El contador de la
            // campanita se pide solo cada 5 minutos con la pestaña abierta: no cuenta como uso.
            if (!$request->routeIs('notifications.summary')) {
                \App\Support\Activity::seen($user, $companyId, 'web');
            }
        } else {
            $tenancy->forget();
        }

        return $next($request);
    }
}
