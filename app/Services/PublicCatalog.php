<?php

namespace App\Services;

use App\Models\Combo;
use App\Models\Company;
use App\Models\CompanySetting;
use App\Models\Product;
use App\Models\Service;
use App\Models\ServicePackage;
use App\Support\Tenancy;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

/**
 * Datos del catálogo público de una empresa: lo comparten la página web y el
 * PDF. Solo incluye lo activo y marcado «Mostrar en el catálogo», según los
 * módulos del plan. De los productos nunca expone costo, SKU ni existencias:
 * solo si está agotado.
 */
class PublicCatalog
{
    public const BRAND = '#a85585';
    public const BRAND_SOFT = '#f6cfe0';
    public const BRAND_ROSE = '#cf7f92';

    /** Empresa publicada con ese enlace, o null (catálogo apagado, empresa inactiva o sin suscripción vigente). */
    public function findCompany(string $slug): ?Company
    {
        $settings = CompanySetting::where('catalog_slug', $slug)->where('catalog_enabled', true)->first();
        $company = $settings?->company;

        if (!$company || !$company->active || !$company->hasAccess()) {
            return null;
        }

        // Fija la empresa (y su zona horaria) para el resto del request.
        app(Tenancy::class)->set($company->id);
        CompanySetting::forget($company->id);

        return $company;
    }

    public function build(Company $company): array
    {
        $settings = CompanySetting::current($company->id);
        $sections = [];

        if ($company->planAllows('catalog')) {
            $sections[] = $this->section('servicios', 'Servicios', 'bi-scissors', $this->services($company));
        }
        if ($company->planAllows('inventory')) {
            $sections[] = $this->section('productos', 'Productos', 'bi-bag-heart', $this->products($company));
        }
        if ($company->planAllows('catalog')) {
            $sections[] = $this->section('promociones', 'Promociones', 'bi-stars', $this->promotions($company));
        }
        $sections = array_values(array_filter($sections, fn ($s) => $s['count'] > 0));

        $logoPath = $company->logo && Storage::disk('public')->exists($company->logo) ? $company->logo : null;

        return [
            'company'   => $company,
            'settings'  => $settings,
            'currency'  => $settings->currency_symbol ?: 'Bs',
            'url'       => $settings->catalogUrl(),
            'whatsapp'  => $settings->catalogWhatsappNumber(),
            'message'   => $settings->catalog_message,
            'logo_url'  => $logoPath ? asset('storage/' . $logoPath) : null,
            'logo_file' => $logoPath ? Storage::disk('public')->path($logoPath) : null,
            'colors'    => $this->colors($company->primary_color),
            'sections'  => $sections,
            'total'     => array_sum(array_column($sections, 'count')),
        ];
    }

    /** Conteo para la pantalla de configuración: publicados y sin imagen, por tipo. */
    public function summary(Company $company): array
    {
        $count = function ($query) {
            $items = (clone $query)->get(['id', 'image']);
            return ['total' => $items->count(), 'without_image' => $items->whereNull('image')->count()];
        };

        return [
            'servicios'   => $company->planAllows('catalog') ? $count(Service::where('company_id', $company->id)->inCatalog()) : null,
            'productos'   => $company->planAllows('inventory') ? $count($this->productQuery($company)) : null,
            'promociones' => $company->planAllows('catalog') ? [
                'total'         => Combo::where('company_id', $company->id)->inCatalog()->count() + ServicePackage::where('company_id', $company->id)->inCatalog()->count(),
                'without_image' => Combo::where('company_id', $company->id)->inCatalog()->whereNull('image')->count() + ServicePackage::where('company_id', $company->id)->inCatalog()->whereNull('image')->count(),
            ] : null,
        ];
    }

    /**
     * Prepara los datos para el PDF: cada imagen se recorta a la medida exacta
     * (dompdf no recorta) y se guarda en cache en el disco público.
     */
    public function forPdf(array $data): array
    {
        foreach ($data["sections"] as &$section) {
            foreach ($section["groups"] as &$group) {
                foreach ($group["items"] as &$item) {
                    $item["pdf_image"] = $item["image_file"] ? $this->pdfImage($item["image_file"], 320, 240) : null;
                }
            }
        }
        unset($section, $group, $item);
        $data["pdf_logo"] = $data["logo_file"] ? $this->pdfImage($data["logo_file"], 300, 300) : null;

        return $data;
    }

    protected function pdfImage(string $file, int $w, int $h): ?string
    {
        $dir = Storage::disk("public")->path("catalog/_pdf");
        $target = $dir . DIRECTORY_SEPARATOR . md5($file . "|" . @filemtime($file) . "|" . $w . "x" . $h) . ".jpg";
        if (!is_file($target)) {
            $jpeg = app(ImageService::class)->coverFromFile($file, $w, $h);
            if ($jpeg === null) {
                return null;
            }
            if (!is_dir($dir)) {
                @mkdir($dir, 0775, true);
            }
            file_put_contents($target, $jpeg);
        }

        return $target;
    }

    /** Palabras que quedan en minúscula dentro de un título. */
    protected const SMALL_WORDS = ["de", "del", "la", "las", "el", "los", "y", "e", "o", "u", "a", "al", "en", "con", "para", "por", "sin", "x"];

    /**
     * Los textos se guardan en MAYÚSCULAS; en el catálogo se ven mejor como
     * título («Corte de Cabello»). Si el texto ya tiene minúsculas, se respeta.
     */
    public static function title(?string $text): string
    {
        $text = trim((string) $text);
        if ($text === "" || $text !== mb_strtoupper($text)) {
            return $text;
        }
        $words = explode(" ", mb_convert_case(mb_strtolower($text), MB_CASE_TITLE));
        foreach ($words as $i => $w) {
            if ($i > 0 && in_array(mb_strtolower($w), self::SMALL_WORDS, true)) {
                $words[$i] = mb_strtolower($w);
            }
        }

        return implode(" ", $words);
    }

    /** Igual que title(), pero como oración: solo la primera letra de cada frase en mayúscula. */
    public static function sentence(?string $text): ?string
    {
        $text = trim((string) $text);
        if ($text === "") {
            return null;
        }
        if ($text !== mb_strtoupper($text)) {
            return $text;
        }

        return preg_replace_callback("/(^|[.!?¡¿
]\s*)(\p{Ll})/u", fn ($m) => $m[1] . mb_strtoupper($m[2]), mb_strtolower($text));
    }

    // ---- Secciones ----

    protected function section(string $key, string $label, string $icon, Collection $groups): array
    {
        return [
            'key'    => $key,
            'label'  => $label,
            'icon'   => $icon,
            'groups' => $groups->values()->all(),
            'count'  => $groups->sum(fn ($g) => count($g['items'])),
        ];
    }

    /** Agrupa por categoría; «Otros» al final. */
    protected function grouped(Collection $items, string $other): Collection
    {
        return $items->groupBy(fn ($i) => $i['category'] ?: '')
            ->sortKeys(SORT_NATURAL | SORT_FLAG_CASE)
            ->sortBy(fn ($rows, $name) => $name === '' ? 1 : 0)
            ->map(fn ($rows, $name) => ['name' => $name ?: $other, 'items' => $rows->values()->all()]);
    }

    protected function services(Company $company): Collection
    {
        $items = Service::where('company_id', $company->id)->inCatalog()
            ->with('category')->orderBy('name')->get()
            ->map(fn (Service $s) => $this->item($s, [
                'category' => $s->category?->active ? self::title($s->category->name) : null,
                'meta'     => $s->duration_minutes ? $this->duration((int) $s->duration_minutes) : null,
                'meta_icon' => 'bi-clock',
            ]));

        return $this->grouped($items, 'Otros servicios');
    }

    protected function productQuery(Company $company)
    {
        // Solo productos de venta: nunca insumos ni materia prima.
        return Product::where('company_id', $company->id)->inCatalog()
            ->where(fn ($q) => $q->where('products.category', 'product')->orWhereNull('products.category'));
    }

    protected function products(Company $company): Collection
    {
        $items = $this->productQuery($company)->with(['category', 'brand'])->orderBy('name')->get()
            ->map(function (Product $p) {
                $category = $p->getRelation('category');

                return $this->item($p, [
                    'category'  => $category?->active ? self::title($category->name) : null,
                    'meta'      => $p->brand ? self::title($p->brand->name) : null,
                    'meta_icon' => 'bi-award',
                    'sold_out'  => (float) $p->current_stock <= 0,
                ]);
            });

        return $this->grouped($items, 'Otros productos');
    }

    protected function promotions(Company $company): Collection
    {
        $combos = Combo::where('company_id', $company->id)->inCatalog()
            ->with(['items.service', 'items.product'])->orderBy('sort_order')->orderBy('name')->get()
            ->map(function (Combo $c) {
                $list = $c->listPrice();

                return $this->item($c, [
                    'kind'       => 'Combo',
                    'includes'   => $c->items->map(fn ($i) => ((float) $i->quantity != 1 ? rtrim(rtrim(number_format((float) $i->quantity, 2), '0'), '.') . '× ' : '') . self::title($i->name()))->all(),
                    'list_price' => $list > (float) $c->price ? $list : null,
                ]);
            });

        $packages = ServicePackage::where('company_id', $company->id)->inCatalog()
            ->with('items.service')->orderBy('sort_order')->orderBy('name')->get()
            ->map(function (ServicePackage $p) {
                $list = $p->listPrice();
                $sessions = $p->totalSessions();

                return $this->item($p, [
                    'kind'       => 'Paquete',
                    'includes'   => $p->items->map(fn ($i) => $i->quantity . '× ' . self::title($i->service?->name ?? '?'))->all(),
                    'meta'       => $sessions . ' ' . ($sessions === 1 ? 'sesión' : 'sesiones') . ' · ' . $p->validityLabel(),
                    'meta_icon'  => 'bi-calendar-check',
                    'list_price' => $list > (float) $p->price ? $list : null,
                ]);
            });

        $rows = collect();
        if ($combos->isNotEmpty()) {
            $rows->push(['name' => 'Combos', 'items' => $combos->values()->all()]);
        }
        if ($packages->isNotEmpty()) {
            $rows->push(['name' => 'Paquetes de sesiones', 'items' => $packages->values()->all()]);
        }

        return $rows;
    }

    protected function item($model, array $extra): array
    {
        $image = $model->image && Storage::disk('public')->exists($model->image) ? $model->image : null;

        return $extra + [
            'name'        => self::title($model->name),
            'description' => self::sentence($model->description),
            'price'       => (float) $model->price,
            'image_url'   => $image ? asset('storage/' . $image) : null,
            'image_file'  => $image ? Storage::disk('public')->path($image) : null,
            'initial'     => mb_strtoupper(mb_substr(trim($model->name), 0, 1)),
            'meta'        => null,
            'meta_icon'   => null,
            'sold_out'    => false,
            'kind'        => null,
            'includes'    => [],
            'list_price'  => null,
        ];
    }

    protected function duration(int $minutes): string
    {
        if ($minutes < 60) {
            return $minutes . ' min';
        }
        $h = intdiv($minutes, 60);
        $m = $minutes % 60;

        return $h . ' h' . ($m ? ' ' . $m . ' min' : '');
    }

    /**
     * Colores de la página: el color de la empresa si es lo bastante oscuro
     * para leer texto blanco encima; si no (o no tiene), los de Glamora.
     */
    public function colors(?string $hex): array
    {
        $primary = self::BRAND;
        if ($hex && preg_match('/^#?([0-9a-f]{6})$/i', $hex, $m)) {
            [$r, $g, $b] = array_map('hexdec', str_split($m[1], 2));
            $lum = (0.2126 * $r + 0.7152 * $g + 0.0722 * $b) / 255;
            if ($lum < 0.55) {
                $primary = '#' . strtolower($m[1]);
            }
        }

        return [
            'primary' => $primary,
            'soft'    => $primary === self::BRAND ? self::BRAND_SOFT : $this->mix($primary, 0.78),
            'rose'    => $primary === self::BRAND ? self::BRAND_ROSE : $this->mix($primary, 0.35),
            'tint'    => $this->mix($primary, 0.93),
        ];
    }

    /** Mezcla el color con blanco ($amount = 0 → igual, 1 → blanco). */
    protected function mix(string $hex, float $amount): string
    {
        [$r, $g, $b] = array_map('hexdec', str_split(ltrim($hex, '#'), 2));
        $f = fn ($c) => str_pad(dechex((int) round($c + (255 - $c) * $amount)), 2, '0', STR_PAD_LEFT);

        return '#' . $f($r) . $f($g) . $f($b);
    }
}
