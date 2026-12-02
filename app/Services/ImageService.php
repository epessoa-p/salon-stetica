<?php

namespace App\Services;

use DomainException;
use Illuminate\Http\UploadedFile;

/**
 * Utilidades de imagen con GD: abrir una subida (enderezándola según su EXIF)
 * y convertirla a JPEG con el lado mayor limitado. La usan las fotos de los
 * clientes y las imágenes del catálogo.
 */
class ImageService
{
    /** Abre la imagen y la endereza según su orientación EXIF (fotos de celular). */
    public function load(UploadedFile $file)
    {
        $data = file_get_contents($file->getRealPath());
        $image = @imagecreatefromstring($data);
        if (!$image) {
            throw new DomainException('El archivo no es una imagen válida (usa JPG, PNG o WEBP).');
        }

        if (function_exists('exif_read_data') && in_array(strtolower($file->getClientOriginalExtension()), ['jpg', 'jpeg'], true)) {
            $exif = @exif_read_data($file->getRealPath());
            $image = match ((int) ($exif['Orientation'] ?? 1)) {
                3       => imagerotate($image, 180, 0),
                6       => imagerotate($image, -90, 0),
                8       => imagerotate($image, 90, 0),
                default => $image,
            };
        }

        return $image;
    }

    /** JPEG con el lado mayor limitado a $max píxeles. */
    public function jpeg($image, int $max, int $quality = 82): string
    {
        [$w, $h] = [imagesx($image), imagesy($image)];
        $scale = min(1, $max / max($w, $h));
        [$nw, $nh] = [max(1, (int) round($w * $scale)), max(1, (int) round($h * $scale))];

        $canvas = imagecreatetruecolor($nw, $nh);
        imagefill($canvas, 0, 0, imagecolorallocate($canvas, 255, 255, 255)); // fondo blanco para PNG con transparencia
        imagecopyresampled($canvas, $image, 0, 0, 0, 0, $nw, $nh, $w, $h);

        ob_start();
        imagejpeg($canvas, null, $quality);
        imagedestroy($canvas);

        return ob_get_clean();
    }
    /**
     * JPEG de exactamente $w × $h recortando al centro (como object-fit: cover).
     * Lo usa el PDF del catálogo, que no sabe recortar imágenes.
     */
    public function coverFromFile(string $path, int $w, int $h, int $quality = 80): ?string
    {
        $image = @imagecreatefromstring((string) @file_get_contents($path));
        if (!$image) {
            return null;
        }
        [$iw, $ih] = [imagesx($image), imagesy($image)];
        $scale = max($w / $iw, $h / $ih);
        [$cw, $ch] = [(int) round($w / $scale), (int) round($h / $scale)];
        [$sx, $sy] = [(int) floor(($iw - $cw) / 2), (int) floor(($ih - $ch) / 2)];

        $canvas = imagecreatetruecolor($w, $h);
        imagefill($canvas, 0, 0, imagecolorallocate($canvas, 255, 255, 255));
        imagecopyresampled($canvas, $image, 0, 0, $sx, $sy, $w, $h, $cw, $ch);
        imagedestroy($image);

        ob_start();
        imagejpeg($canvas, null, $quality);
        imagedestroy($canvas);

        return ob_get_clean();
    }
}
