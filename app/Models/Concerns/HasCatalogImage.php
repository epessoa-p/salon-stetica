<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;

/**
 * Imagen y visibilidad en el catálogo público (servicios, productos, combos
 * y paquetes). La imagen se guarda con CatalogImageService.
 */
trait HasCatalogImage
{
    public function initializeHasCatalogImage(): void
    {
        $this->mergeFillable(['show_in_catalog']);
        $this->mergeCasts(['show_in_catalog' => 'boolean']);
        $this->append('image_url');
    }

    public function getImageUrlAttribute(): ?string
    {
        return $this->image ? asset('storage/' . $this->image) : null;
    }

    /** Activos y marcados para el catálogo público. */
    public function scopeInCatalog(Builder $query): Builder
    {
        return $query->where($this->qualifyColumn('active'), true)->where($this->qualifyColumn('show_in_catalog'), true);
    }
}
