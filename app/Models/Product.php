<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasCatalogImage;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Product extends Model
{
    use BelongsToCompany, HasCatalogImage, HasFactory, SoftDeletes;

    protected $fillable = [
        'company_id', 'product_category_id', 'brand_id', 'name', 'sku', 'description',
        'unit', 'cost', 'price', 'min_stock', 'current_stock', 'active',
    ];

    protected $casts = [
        'cost' => 'decimal:2',
        'price' => 'decimal:2',
        'min_stock' => 'decimal:2',
        'current_stock' => 'decimal:2',
        'active' => 'boolean',
        'deleted_at' => 'datetime',
    ];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ProductCategory::class, 'product_category_id');
    }

    /**
     * La categoría (fila de product_categories). Ojo: $product->category NO sirve:
     * la tabla tiene una columna antigua `category` (product/raw_material/supply)
     * que tapa a la relación y devuelve ese texto.
     */
    public function categoryRow(): ?ProductCategory
    {
        return $this->relationLoaded('category') ? $this->getRelation('category') : $this->category()->first();
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    public function movements(): HasMany
    {
        return $this->hasMany(InventoryMovement::class);
    }

    /** Existencias por almacén (la suma es current_stock). */
    public function stocks(): HasMany
    {
        return $this->hasMany(ProductStock::class);
    }

    public function isLowStock(): bool
    {
        return $this->min_stock > 0 && $this->current_stock <= $this->min_stock;
    }
}
