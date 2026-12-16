<?php

namespace App\Http\Controllers\System;

use App\Http\Controllers\Controller;
use App\Models\Permission;
use App\Models\SystemUpdate;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Plataforma › Novedades (solo super admin): lo que se anuncia a todas las
 * empresas activas en la campanita. Normalmente llegan con el script .sql de
 * cada entrega; aquí se corrigen, se ocultan o se escriben a mano.
 */
class SystemUpdateController extends Controller
{
    public function index()
    {
        return view('system.updates.index', [
            'updates' => SystemUpdate::query()->orderByDesc('published_at')->orderByDesc('id')->paginate(25),
        ]);
    }

    public function create()
    {
        return view('system.updates.form', [
            'update'      => new SystemUpdate(['kind' => 'nuevo', 'active' => true, 'published_at' => now()]),
            'permissions' => $this->permissions(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        SystemUpdate::create($data);

        return redirect()->route('system-updates.index')->with('success', 'Novedad guardada. ' . $this->whenVisible($data));
    }

    public function edit(SystemUpdate $systemUpdate)
    {
        return view('system.updates.form', ['update' => $systemUpdate, 'permissions' => $this->permissions()]);
    }

    public function update(Request $request, SystemUpdate $systemUpdate)
    {
        $data = $this->validated($request, $systemUpdate);
        $systemUpdate->update($data);

        return redirect()->route('system-updates.index')->with('success', 'Novedad actualizada. ' . $this->whenVisible($data));
    }

    public function destroy(SystemUpdate $systemUpdate)
    {
        $systemUpdate->delete();

        return redirect()->route('system-updates.index')->with('success', 'Novedad eliminada.');
    }

    protected function whenVisible(array $data): string
    {
        if (!$data['active']) {
            return 'Está oculta: nadie la ve.';
        }

        return $data['published_at']->isFuture()
            ? 'Se mostrará desde el ' . $data['published_at']->format('d/m/Y H:i') . '.'
            : 'Ya aparece en la campanita.';
    }

    /** Permisos para limitar quién la ve: slug => nombre. */
    protected function permissions(): array
    {
        return Permission::query()->orderBy('slug')->pluck('name', 'slug')->all();
    }

    protected function validated(Request $request, ?SystemUpdate $update = null): array
    {
        $data = $request->validate([
            'title'        => ['required', 'string', 'max:150'],
            'body'         => ['nullable', 'string', 'max:5000'],
            'kind'         => ['required', Rule::in(array_keys(SystemUpdate::KINDS))],
            'permission'   => ['nullable', 'string', Rule::exists('permissions', 'slug')],
            'link'         => ['nullable', 'string', 'max:255', 'regex:#^(/|https?://)#i'],
            'published_at' => ['required', 'date'],
            'code'         => ['nullable', 'string', 'max:60', 'regex:/^[a-z0-9-]+$/', Rule::unique('system_updates', 'code')->ignore($update?->id)],
        ], [
            'title.required'        => 'Escribe el título de la novedad.',
            'link.regex'            => 'El enlace empieza con / (una pantalla de Glamora, p. ej. /admin/reports) o con https://.',
            'published_at.required' => 'Indica desde cuándo se muestra.',
            'code.regex'            => 'La clave va en minúsculas, números y guiones (p. ej. 2026-12-14-campanita).',
            'code.unique'           => 'Ya hay una novedad con esa clave.',
        ]);

        $published = \Carbon\Carbon::parse($data['published_at']);
        // La clave hace idempotentes los scripts; si no se escribe, se arma con la fecha y el título.
        $code = $data['code'] ?? $update?->code;
        if (!$code) {
            $code = Str::limit($published->format('Y-m-d') . '-' . Str::slug($data['title']), 60, '');
            $base = $code;
            for ($i = 2; SystemUpdate::where('code', $code)->exists(); $i++) {
                $code = Str::limit($base, 56, '') . '-' . $i;
            }
        }

        return [
            'code'         => $code,
            'title'        => trim($data['title']),
            'body'         => trim((string) ($data['body'] ?? '')) ?: null,
            'kind'         => $data['kind'],
            'permission'   => ($data['permission'] ?? null) ?: null,
            'link'         => ($data['link'] ?? null) ?: null,
            'published_at' => $published,
            'active'       => $request->boolean('active'),
        ];
    }
}
