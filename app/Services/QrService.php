<?php

namespace App\Services;

use chillerlan\QRCode\Common\EccLevel;
use chillerlan\QRCode\Data\QRMatrix;
use chillerlan\QRCode\Output\QRGdImagePNG;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use Illuminate\Support\Facades\Cache;

/**
 * Códigos QR en PNG (con GD). Módulos color ciruela y esquinas en el rosa de
 * Glamora: buen contraste para que cualquier celular lo lea.
 */
class QrService
{
    /** PNG del QR de $text, de aproximadamente $size píxeles de lado. Cacheado un día. */
    public function png(string $text, int $size = 400): string
    {
        $size = max(120, min(2000, $size));

        // En base64: el cache puede ser la base de datos, que no acepta binario.
        return base64_decode(Cache::remember('qr:' . md5($text) . ':' . $size, now()->addDay(), function () use ($text, $size) {
            // La escala (píxeles por módulo) sale del tamaño real del código más el margen.
            $modules = (new QRCode(new QROptions(['eccLevel' => EccLevel::M, 'addQuietzone' => false])))->addByteSegment($text)->getQRMatrix()->getSize() + 4;
            $scale = max(3, (int) round($size / $modules));

            $options = new QROptions([
                'outputInterface' => QRGdImagePNG::class,
                'outputBase64'    => false,
                'eccLevel'        => EccLevel::M,
                'scale'           => $scale,
                'quietzoneSize'   => 2,
                'moduleValues'    => [
                    QRMatrix::M_DATA_DARK      => [59, 29, 47],
                    QRMatrix::M_FINDER_DARK    => [168, 85, 133],
                    QRMatrix::M_FINDER_DOT     => [59, 29, 47],
                    QRMatrix::M_ALIGNMENT_DARK => [59, 29, 47],
                ],
            ]);

            return base64_encode((new QRCode($options))->render($text));
        }));
    }

    /** data:image/png;base64,... para incrustarlo (PDF). */
    public function dataUri(string $text, int $size = 400): string
    {
        return 'data:image/png;base64,' . base64_encode($this->png($text, $size));
    }
}
