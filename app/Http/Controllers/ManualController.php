<?php

namespace App\Http\Controllers;

use App\Support\Manual;
use Illuminate\Http\Request;

/** Manual de uso (web): temas filtrados por permisos y plan del usuario. */
class ManualController extends Controller
{
    public function index(Request $request)
    {
        $user = auth()->user();
        $articles = Manual::for($user, $user->getCurrentCompany());

        $modules = Manual::modulesFor($articles);
        $module = collect($modules)->pluck('key')->contains($request->input('m')) ? $request->input('m') : null;

        return view('help.manual', [
            'articles' => $articles,
            'modules'  => $modules,
            // ?m=agenda abre el manual en ese módulo (el botón «?» de cada pantalla).
            'module'   => $module,
            'query'    => (string) $request->input('q'),
        ]);
    }
}
