<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\CompanySetting;
use App\Models\Service;
use App\Models\ServiceCategory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use App\Services\CatalogImageService;
use App\Services\PublicCatalog;
use Illuminate\Validation\Rule;

/** Catálogo de servicios desde la app: ver, crear y editar (mismos permisos que la web). */
class CatalogController extends ApiController
{
    public function services(Request $request): JsonResponse
    {
        if ($r = $this->guard('services.view')) {
            return $r;
        }

        $companyId = $this->company()->id;
        $term = trim((string) $request->input('q'));

        $services = Service::with('category:id,name')->where('company_id', $companyId)
            ->when($term !== '', fn ($q) => $q->where('name', 'like', "%{$term}%"))
            ->orderByDesc('active')->orderBy('name')->get();

        return response()->json([
            'services'   => $services->map(fn ($s) => $this->row($s))->values(),
            'categories' => $this->categories($companyId),
            'can'        => [
                'create'          => $this->can('services.create'),
                'edit'            => $this->can('services.edit'),
                'create_category' => $this->can('service-categories.create'),
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        if ($r = $this->guard('services.create')) {
            return $r;
        }

        $company = $this->company();
        if (!$company->canCreate('services')) {
            return $this->fail(403, 'plan_limit', 'Alcanzaste el límite de servicios de tu plan.');
        }

        $service = Service::create($this->validated($request) + [
            'company_id' => $company->id,
            'created_by' => auth()->id(),
        ]);

        return response()->json(['message' => 'Servicio creado.', 'service' => $this->row($service->load('category'))], 201);
    }

    public function update(Request $request, Service $service): JsonResponse
    {
        if ($r = $this->guard('services.edit')) {
            return $r;
        }
        if ($service->company_id !== $this->company()->id) {
            return $this->fail(404, 'not_found', 'Servicio no encontrado.');
        }

        $service->update($this->validated($request));

        return response()->json(['message' => 'Servicio actualizado.', 'service' => $this->row($service->fresh('category'))]);
    }

    /** Alta rápida de categoría desde el formulario de servicio. */
    public function storeCategory(Request $request): JsonResponse
    {
        if ($r = $this->guard('service-categories.create')) {
            return $r;
        }

        $companyId = $this->company()->id;
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120', Rule::unique('service_categories', 'name')->where('company_id', $companyId)->whereNull('deleted_at')],
        ], ['name.required' => 'Escribe el nombre de la categoría.', 'name.unique' => 'Ya existe una categoría con ese nombre.']);

        $category = ServiceCategory::create([
            'company_id' => $companyId,
            'name'       => mb_strtoupper(trim($data['name'])),
            'active'     => true,
            'created_by' => auth()->id(),
        ]);

        return response()->json(['id' => $category->id, 'name' => $category->name], 201);
    }

    /** Sube (o reemplaza) la imagen del servicio. Multipart: image. */
    public function storeImage(Request $request, Service $service, CatalogImageService $images): JsonResponse
    {
        if ($r = $this->guard("services.edit")) {
            return $r;
        }
        if ($service->company_id !== $this->company()->id) {
            return $this->fail(404, "not_found", "Servicio no encontrado.");
        }
        if (!$request->hasFile("image")) {
            return $this->fail(422, "image_required", "Elige una imagen.");
        }
        $images->validateRequest($request);
        $images->store($service, $request->file("image"));

        return response()->json(["message" => "Imagen actualizada.", "service" => $this->row($service->fresh("category"))]);
    }

    public function destroyImage(Service $service, CatalogImageService $images): JsonResponse
    {
        if ($r = $this->guard("services.edit")) {
            return $r;
        }
        if ($service->company_id !== $this->company()->id) {
            return $this->fail(404, "not_found", "Servicio no encontrado.");
        }
        $images->remove($service);

        return response()->json(["message" => "Imagen quitada.", "service" => $this->row($service->fresh("category"))]);
    }

    /** Catálogo en línea: estado, enlace, QR y PDF. */
    public function catalogSettings(PublicCatalog $catalog): JsonResponse
    {
        if ($r = $this->guard("services.view")) {
            return $r;
        }

        return response()->json($this->catalogRow($catalog));
    }

    public function updateCatalogSettings(Request $request, PublicCatalog $catalog): JsonResponse
    {
        if ($r = $this->guard("settings.edit")) {
            return $r;
        }
        $company = $this->company();

        $data = $request->validate([
            "enabled"  => ["required", "boolean"],
            "slug"     => [
                Rule::requiredIf($request->boolean("enabled")), "nullable", "string", "min:3", "max:60",
                "regex:/^[a-z0-9]+(-[a-z0-9]+)*$/", Rule::notIn(CompanySetting::RESERVED_SLUGS),
                Rule::unique("company_settings", "catalog_slug")->ignore($company->id, "company_id"),
            ],
            "whatsapp" => ["nullable", "string", "max:30", "regex:/^[0-9+\-\s()]*$/"],
            "message"  => ["nullable", "string", "max:255"],
        ], [
            "slug.required" => "Para publicar el catálogo elige su enlace.",
            "slug.min"      => "El enlace debe tener al menos 3 caracteres.",
            "slug.regex"    => "El enlace solo puede tener letras minúsculas sin tilde, números y guiones (ej.: salon-bella).",
            "slug.not_in"   => "Ese enlace está reservado. Elige otro.",
            "slug.unique"   => "Ese enlace ya lo usa otro salón. Elige otro.",
            "whatsapp.regex" => "El WhatsApp solo puede tener números, espacios, + y guiones.",
        ]);

        $setting = CompanySetting::firstOrNew(["company_id" => $company->id]);
        $setting->fill([
            "catalog_enabled"  => (bool) $data["enabled"],
            "catalog_slug"     => ($data["slug"] ?? null) ?: null,
            "catalog_whatsapp" => trim((string) ($data["whatsapp"] ?? "")) ?: null,
            "catalog_message"  => trim((string) ($data["message"] ?? "")) ?: null,
        ])->save();
        CompanySetting::forget($company->id);

        return response()->json(["message" => $setting->catalog_enabled ? "Catálogo publicado." : "Cambios guardados."] + $this->catalogRow($catalog));
    }

    protected function catalogRow(PublicCatalog $catalog): array
    {
        $company = $this->company();
        $setting = CompanySetting::firstOrNew(["company_id" => $company->id]);
        $setting->setRelation("company", $company);
        $slug = $setting->catalog_slug;
        $published = $setting->catalogPublished() && $company->active && $company->hasAccess();

        return [
            "enabled"        => (bool) $setting->catalog_enabled,
            "published"      => $published,
            "slug"           => $slug,
            "suggested_slug" => $slug ?: CompanySetting::suggestCatalogSlug($company),
            "base_url"       => url("catalogo") . "/",
            "whatsapp"       => $setting->catalog_whatsapp,
            "company_phone"  => $company->phone,
            "message"        => $setting->catalog_message,
            "url"            => $published ? route("public-catalog.show", $slug) : null,
            "pdf_url"        => $published ? route("public-catalog.pdf", $slug) : null,
            "qr_url"         => $published ? route("public-catalog.qr", ["slug" => $slug, "size" => 600]) : null,
            "summary"        => $catalog->summary($company),
            "can_edit"       => $this->can("settings.edit"),
        ];
    }

    // ---- Helpers ----

    protected function guard(string $permission): ?JsonResponse
    {
        if ($r = $this->planMissing('catalog')) {
            return $r;
        }

        return $this->can($permission) ? null : $this->forbidden();
    }

    protected function validated(Request $request): array
    {
        $companyId = $this->company()->id;
        $data = $request->validate([
            'name'                => ['required', 'string', 'max:255'],
            'service_category_id' => ['nullable', Rule::exists('service_categories', 'id')->where('company_id', $companyId)->whereNull('deleted_at')],
            'price'               => ['required', 'numeric', 'min:0', new \App\Rules\AmountStep($companyId)],
            'duration_minutes'    => ['nullable', 'integer', 'min:5', 'max:1440'],
            'description'         => ['nullable', 'string', 'max:2000'],
            'active'              => ['nullable', 'boolean'],
            'show_in_catalog'     => ['nullable', 'boolean'],
        ], [
            'name.required'  => 'Escribe el nombre del servicio.',
            'price.required' => 'Indica el precio.',
            'service_category_id.exists' => 'La categoría no es de este salón.',
        ]);
        $data['name'] = mb_strtoupper(trim($data['name']));
        $data['active'] = $request->boolean('active', true);
        $data['show_in_catalog'] = $request->boolean('show_in_catalog', true);

        return $data;
    }

    protected function categories(int $companyId): array
    {
        return ServiceCategory::where('company_id', $companyId)->where('active', true)->orderBy('name')->get(['id', 'name'])
            ->map(fn ($c) => ['id' => $c->id, 'name' => $c->name])->all();
    }

    protected function row(Service $s): array
    {
        return [
            'id'          => $s->id,
            'name'        => $s->name,
            'price'       => (float) $s->price,
            'duration'    => $s->duration_minutes,
            'description' => $s->description,
            'active'      => (bool) $s->active,
            'show_in_catalog' => (bool) $s->show_in_catalog,
            'image_url'   => $s->image_url,
            'category'    => $s->category ? ['id' => $s->category->id, 'name' => $s->category->name] : null,
        ];
    }
}
