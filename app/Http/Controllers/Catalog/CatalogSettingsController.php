<?php

namespace App\Http\Controllers\Catalog;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\CompanySetting;
use App\Services\PublicCatalog;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * «Catálogo en línea»: publicar el catálogo, elegir su enlace y compartirlo
 * (enlace, QR y PDF). Verlo exige services.view; cambiarlo, settings.edit.
 */
class CatalogSettingsController extends Controller
{
    public function index(Request $request, PublicCatalog $catalog)
    {
        $company = $this->company($request);
        $user = auth()->user();

        if (!$company) {
            return view('catalog.online.index', [
                'company'   => null,
                'companies' => $user->is_super_admin ? Company::orderBy('name')->get(['id', 'name']) : collect(),
            ]);
        }

        $setting = CompanySetting::firstOrNew(['company_id' => $company->id]);
        $setting->setRelation('company', $company);

        return view('catalog.online.index', [
            'company'    => $company,
            'companies'  => $user->is_super_admin ? Company::orderBy('name')->get(['id', 'name']) : collect(),
            'setting'    => $setting,
            'canEdit'    => $this->canEdit($company),
            'suggested'  => $setting->catalog_slug ?: CompanySetting::suggestCatalogSlug($company),
            'summary'    => $catalog->summary($company),
            'published'  => $setting->catalogPublished() && $company->active && $company->hasAccess(),
            'baseUrl'    => url('catalogo') . '/',
        ]);
    }

    public function update(Request $request)
    {
        $company = $this->company($request) ?? abort(404);
        abort_unless($this->canEdit($company), 403);

        $data = $request->validate([
            'catalog_slug'     => [
                Rule::requiredIf($request->boolean('catalog_enabled')), 'nullable', 'string', 'min:3', 'max:60',
                'regex:/^[a-z0-9]+(-[a-z0-9]+)*$/', Rule::notIn(CompanySetting::RESERVED_SLUGS),
                Rule::unique('company_settings', 'catalog_slug')->ignore($company->id, 'company_id'),
            ],
            'catalog_whatsapp' => ['nullable', 'string', 'max:30', 'regex:/^[0-9+\-\s()]*$/'],
            'catalog_message'  => ['nullable', 'string', 'max:255'],
        ], [
            'catalog_slug.required' => 'Para publicar el catálogo elige su enlace.',
            'catalog_slug.min'      => 'El enlace debe tener al menos 3 caracteres.',
            'catalog_slug.max'      => 'El enlace puede tener hasta 60 caracteres.',
            'catalog_slug.regex'    => 'El enlace solo puede tener letras minúsculas sin tilde, números y guiones (ej.: salon-bella).',
            'catalog_slug.not_in'   => 'Ese enlace está reservado. Elige otro.',
            'catalog_slug.unique'   => 'Ese enlace ya lo usa otro salón. Elige otro.',
            'catalog_whatsapp.regex' => 'El WhatsApp solo puede tener números, espacios, + y guiones.',
            'catalog_message.max'   => 'El mensaje de bienvenida puede tener hasta 255 caracteres.',
        ]);

        $setting = CompanySetting::firstOrNew(['company_id' => $company->id]);
        $setting->fill([
            'catalog_enabled'  => $request->boolean('catalog_enabled'),
            'catalog_slug'     => $data['catalog_slug'] ?? null ?: null,
            'catalog_whatsapp' => trim((string) ($data['catalog_whatsapp'] ?? '')) ?: null,
            'catalog_message'  => trim((string) ($data['catalog_message'] ?? '')) ?: null,
        ])->save();
        CompanySetting::forget($company->id);

        return redirect()->route('catalog-settings.index', auth()->user()->is_super_admin ? ['company_id' => $company->id] : [])
            ->with('success', $setting->catalog_enabled ? 'Catálogo publicado. Ya puedes compartir el enlace y el QR.' : 'Cambios guardados. El catálogo no está publicado.');
    }

    protected function company(Request $request): ?Company
    {
        $user = auth()->user();
        if ($user->is_super_admin && $request->filled('company_id')) {
            return Company::find($request->integer('company_id'));
        }

        return $user->getCurrentCompany();
    }

    protected function canEdit(Company $company): bool
    {
        $user = auth()->user();

        return $user->is_super_admin || $user->hasPermissionInCompany('settings.edit', $company);
    }
}
