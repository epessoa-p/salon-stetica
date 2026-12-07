<?php

namespace App\Http\Controllers\Api\V1;

use App\Support\Manual;
use Illuminate\Http\JsonResponse;

/**
 * Manual de uso para la app: los mismos temas que la web, filtrados por el
 * plan y los permisos del usuario en el salón activo.
 */
class ManualController extends ApiController
{
    public function __invoke(): JsonResponse
    {
        $articles = collect(Manual::for(auth()->user(), $this->company()))
            ->map(function ($a) {
                // La web abre la pantalla con su enlace; la app no lo necesita.
                unset($a['web']['route'], $a['web']['url']);
                return $a;
            })->all();

        return response()->json([
            'modules'  => Manual::modulesFor($articles),
            'articles' => $articles,
        ]);
    }
}
