<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Models\Brand;
use App\Models\Company;
use App\Models\Product;
use App\Models\ProductCategory;
use Illuminate\Http\Request;

class ProductController extends Controller
{
    public function index(Request $request)
    {
        $authUser = auth()->user();
        $search = trim((string) $request->input('q'));

        $query = Product::with(['company', 'category', 'brand'])->latest();

        if (!$authUser->is_super_admin) {
            $query->where('company_id', $authUser->getCurrentCompany()?->id);
        }
        if ($search !== '') {
            $query->where(fn ($q) => $q->where('name', 'like', "%{$search}%")->orWhere('sku', 'like', "%{$search}%"));
        }

        return view('inventory.products.index', [
            'products' => $query->paginate(15)->withQueryString(),
            'search' => $search,
        ]);
    }

    public function create()
    {
        $companyId = $this->resolveCompanyId(request());

        return view('inventory.products.create', array_merge($this->metaFor($companyId), [
            'product' => null,
            'companies' => $this->companiesForUser(),
        ]));
    }

    public function store(Request $request)
    {
        $companyId = $this->resolveCompanyId($request);
        $validated = $this->validateData($request);
        $images = app(\App\Services\CatalogImageService::class);
        $images->validateRequest($request);
        $validated['show_in_catalog'] = $request->boolean('show_in_catalog', true);

        if (!$companyId) {
            return back()->withInput()->withErrors(['company_id' => 'Debes seleccionar una empresa.']);
        }

        $this->assertMetaBelongsToCompany($validated, $companyId);

        $validated['company_id'] = $companyId;
        $validated['sku'] = ($validated['sku'] ?? null) ?: $this->nextSku($companyId);
        $validated['active'] = $request->boolean('active', true);

        // El stock inicial entra al almacén principal, con su movimiento en el kardex.
        $initial = (float) ($validated['current_stock'] ?? 0);
        $validated['current_stock'] = 0;
        $product = \Illuminate\Support\Facades\DB::transaction(function () use ($validated, $initial, $companyId) {
            $validated = $this->createPendingMeta($validated, $companyId);
            $product = Product::create($validated);
            if ($initial > 0) {
                app(\App\Services\StockService::class)->move($product->id, $initial, 'entrada', $companyId, 'STOCK INICIAL', 'Stock inicial del producto');
            }
            return $product;
        });
        $images->fromRequest($product, $request);

        return redirect()->route('products.index')->with('success', 'Producto creado exitosamente.');
    }

    public function edit(Product $product)
    {
        $this->authorizeProduct($product);

        return view('inventory.products.edit', array_merge($this->metaFor($product->company_id), [
            'product' => $product,
            'companies' => $this->companiesForUser(),
        ]));
    }

    public function update(Request $request, Product $product)
    {
        $this->authorizeProduct($product);

        $validated = $this->validateData($request);
        $images = app(\App\Services\CatalogImageService::class);
        $images->validateRequest($request);
        $this->assertMetaBelongsToCompany($validated, $product->company_id);
        $validated['active'] = $request->boolean('active', true);
        $validated['show_in_catalog'] = $request->boolean('show_in_catalog', true);
        unset($validated['company_id']);
        // El stock no se edita aquí; se ajusta desde Existencias/movimientos.
        unset($validated['current_stock']);

        \Illuminate\Support\Facades\DB::transaction(function () use ($product, $validated) {
            $product->update($this->createPendingMeta($validated, $product->company_id));
        });
        $images->fromRequest($product, $request);

        return redirect()->route('products.index')->with('success', 'Producto actualizado exitosamente.');
    }

    public function destroy(Product $product)
    {
        $this->authorizeProduct($product);
        $product->delete();

        return redirect()->route('products.index')->with('success', 'Producto eliminado.');
    }

    /** API (AJAX): categorías y marcas de una empresa (super admin). */
    public function metaByCompany(Company $company)
    {
        if (!auth()->user()->is_super_admin) {
            abort(403);
        }

        return response()->json([
            'categories' => ProductCategory::where('company_id', $company->id)->where('active', true)->orderBy('name')->get(['id', 'name']),
            'brands' => Brand::where('company_id', $company->id)->where('active', true)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    // ---- Helpers ----

    protected function validateData(Request $request): array
    {
        return $request->validate([
            'company_id'          => ['nullable', 'exists:companies,id'],
            // Un id existente, o «new:NOMBRE» (escrito en el buscador): se crea al guardar.
            'product_category_id' => ['nullable', $this->metaRule('product_categories', 'La categoría')],
            'brand_id'            => ['nullable', $this->metaRule('brands', 'La marca')],
            'name'                => ['required', 'string', 'max:255'],
            'sku'                 => ['nullable', 'string', 'max:100'],
            'description'         => ['nullable', 'string'],
            'unit'                => ['nullable', 'string', 'max:50'],
            'cost'                => ['nullable', 'numeric', 'min:0'],
            'price'               => ['required', 'numeric', 'min:0', new \App\Rules\AmountStep()],
            'min_stock'           => ['nullable', 'numeric', 'min:0'],
            'current_stock'       => ['nullable', 'numeric', 'min:0'],
            'active'              => ['nullable', 'boolean'],
        ]);
    }

    protected function metaFor(?int $companyId): array
    {
        return [
            'categories' => $companyId ? ProductCategory::where('company_id', $companyId)->where('active', true)->orderBy('name')->get() : collect(),
            'brands' => $companyId ? Brand::where('company_id', $companyId)->where('active', true)->orderBy('name')->get() : collect(),
        ];
    }

    /** Regla para categoría/marca: id existente o «new:NOMBRE» (2 a 255 caracteres). */
    protected function metaRule(string $table, string $label): \Closure
    {
        return function (string $attribute, $value, \Closure $fail) use ($table, $label) {
            $value = (string) $value;
            if (str_starts_with($value, 'new:')) {
                $len = mb_strlen(trim(mb_substr($value, 4)));
                if ($len < 2 || $len > 255) $fail("$label nueva debe tener entre 2 y 255 caracteres.");
                return;
            }
            if (!ctype_digit($value) || \Illuminate\Support\Facades\DB::table($table)->where('id', $value)->doesntExist()) {
                $fail("$label elegida no es válida.");
            }
        };
    }

    /** Pendiente → id: crea la categoría/marca escrita (o usa la que ya exista con ese nombre). */
    protected function createPendingMeta(array $data, int $companyId): array
    {
        foreach ((['product_category_id' => ProductCategory::class, 'brand_id' => Brand::class]) as $field => $model) {
            $value = (string) ($data[$field] ?? '');
            if (!str_starts_with($value, 'new:')) continue;
            $name = mb_strtoupper(preg_replace('/\s+/u', ' ', trim(mb_substr($value, 4))));
            $row = $model::where('company_id', $companyId)->where('name', $name)->first()
                ?? $model::create(['company_id' => $companyId, 'name' => $name, 'active' => true, 'created_by' => auth()->id()]);
            if (!$row->active) $row->update(['active' => true]);
            $data[$field] = $row->id;
        }

        return $data;
    }

    protected function assertMetaBelongsToCompany(array $data, int $companyId): void
    {
        foreach (['product_category_id', 'brand_id'] as $field) {
            if (str_starts_with((string) ($data[$field] ?? ''), 'new:')) unset($data[$field]);
        }
        if (!empty($data['product_category_id']) && ProductCategory::whereKey($data['product_category_id'])->where('company_id', $companyId)->doesntExist()) {
            abort(422, 'La categoría no pertenece a la empresa.');
        }
        if (!empty($data['brand_id']) && Brand::whereKey($data['brand_id'])->where('company_id', $companyId)->doesntExist()) {
            abort(422, 'La marca no pertenece a la empresa.');
        }
    }

    protected function nextSku(int $companyId): string
    {
        $n = Product::withTrashed()->where('company_id', $companyId)->count() + 1;

        do {
            $sku = 'P-' . str_pad((string) $n, 5, '0', STR_PAD_LEFT);
            $n++;
        } while (Product::withTrashed()->where('company_id', $companyId)->where('sku', $sku)->exists());

        return $sku;
    }

    protected function resolveCompanyId(Request $request): int
    {
        $authUser = auth()->user();
        return $authUser->is_super_admin ? (int) $request->input('company_id') : (int) $authUser->getCurrentCompany()?->id;
    }

    protected function companiesForUser()
    {
        $authUser = auth()->user();
        return $authUser->is_super_admin ? Company::orderBy('name')->get() : collect([$authUser->getCurrentCompany()])->filter();
    }

    protected function authorizeProduct(Product $product): void
    {
        $authUser = auth()->user();
        if (!$authUser->is_super_admin && $product->company_id !== $authUser->getCurrentCompany()?->id) {
            abort(403);
        }
    }
}
