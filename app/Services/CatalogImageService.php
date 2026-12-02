<?php

namespace App\Services;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Imagen de un servicio, producto, combo o paquete. Va al disco `public`
 * porque el catálogo es público: `storage/app/public/catalog/{empresa}/{tipo}/`.
 * Se guarda como JPEG con el lado mayor de 1000 px.
 */
class CatalogImageService
{
    public const MAX = 1000;

    /** Reglas de validación para el campo de la imagen. */
    public const RULES = ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'];

    public const MESSAGES = [
        'image.image' => 'El archivo debe ser una imagen (JPG, PNG o WEBP).',
        'image.mimes' => 'El archivo debe ser una imagen (JPG, PNG o WEBP).',
        'image.max'   => 'La imagen puede pesar hasta 5 MB.',
        'image.uploaded' => 'No se pudo subir la imagen (puede pesar hasta 5 MB).',
    ];

    public function __construct(protected ImageService $images)
    {
    }

    public function store(Model $model, UploadedFile $file): void
    {
        $image = $this->images->load($file);
        $path = 'catalog/' . $model->company_id . '/' . $model->getTable() . '/' . Str::uuid() . '.jpg';
        Storage::disk('public')->put($path, $this->images->jpeg($image, self::MAX, 85));
        imagedestroy($image);

        $old = $model->image;
        $model->forceFill(['image' => $path])->save();
        if ($old) {
            Storage::disk('public')->delete($old);
        }
    }

    public function remove(Model $model): void
    {
        if ($model->image) {
            Storage::disk('public')->delete($model->image);
            $model->forceFill(['image' => null])->save();
        }
    }

    /**
     * Valida la imagen enviada (si hay) antes de guardar el registro: tipo,
     * peso y que realmente se pueda abrir. Así el registro y su imagen se
     * guardan juntos o ninguno.
     */
    public function validateRequest(\Illuminate\Http\Request $request): void
    {
        $request->validate(["image" => self::RULES, "show_in_catalog" => ["nullable", "boolean"]], self::MESSAGES);

        if ($request->hasFile("image")) {
            try {
                imagedestroy($this->images->load($request->file("image")));
            } catch (\DomainException $e) {
                throw \Illuminate\Validation\ValidationException::withMessages(["image" => $e->getMessage()]);
            }
        }
    }

    /** Aplica lo que llegó en el formulario: imagen nueva o «quitar imagen». */
    public function fromRequest(Model $model, \Illuminate\Http\Request $request): void
    {
        if ($request->hasFile('image')) {
            $this->store($model, $request->file('image'));
        } elseif ($request->boolean('remove_image')) {
            $this->remove($model);
        }
    }
}
