<?php

namespace App\Services;

use App\Models\CompanySetting;
use App\Models\GiftCard;
use GdImage;
use Illuminate\Support\Facades\Storage;

/**
 * Imagen de la gift card en JPG, dibujada en el servidor con GD. Es la vista
 * previa que muestra WhatsApp al abrir el enlace público (og:image), con el
 * mismo diseño que «Compartir imagen» (public/js/gift-card-share.js).
 *
 * 1200×630: la proporción que WhatsApp y las redes muestran grande. Se dibuja
 * al doble y se reduce al final: así bordes y letras salen suavizados.
 */
class GiftCardImage
{
    public const WIDTH = 1200;
    public const HEIGHT = 630;

    /** Escala interna (se dibuja a 2400×1260 y se reduce). */
    protected const S = 2;

    protected GdImage $img;

    public function __construct(protected QrService $qr)
    {
    }

    /** ¿El servidor puede dibujarla? (GD con FreeType para las letras). Si no, la página se muestra sin imagen. */
    public static function available(): bool
    {
        return function_exists('imagettftext') && function_exists('imagejpeg');
    }

    /** JPG de la tarjeta. */
    public function jpeg(GiftCard $card, int $quality = 85): string
    {
        $company = $card->company;
        $setting = CompanySetting::current($card->company_id);

        $W = self::WIDTH * self::S;
        $H = self::HEIGHT * self::S;
        $PAD = 60 * self::S;
        $this->img = imagecreatetruecolor($W, $H);
        imagealphablending($this->img, true);

        $this->background($W, $H);
        $white = $this->color(255, 255, 255);

        // Arriba: logo (en placa blanca) y nombre del salón; a la derecha, la etiqueta.
        $x = $PAD;
        $top = $PAD;
        if ($logo = $this->logo($company->logo)) {
            $h = 72 * self::S;
            $w = (int) min(200 * self::S, imagesx($logo) * ($h / imagesy($logo)));
            $this->roundRect($x, $top, $w + 20 * self::S, $h + 12 * self::S, 16 * self::S, $white);
            imagecopyresampled($this->img, $logo, $x + 10 * self::S, $top + 6 * self::S, 0, 0, $w, $h, imagesx($logo), imagesy($logo));
            $x += $w + 40 * self::S;
        }
        $tag = 'GIFT CARD';
        $tagSize = 22 * self::S;
        $tagW = $this->width($tag, 'bold', $tagSize) + 44 * self::S;
        $tagH = 46 * self::S;
        $tagX = $W - $PAD - $tagW;
        $tagY = $top + 18 * self::S;
        $this->roundRect($tagX, $tagY, $tagW, $tagH, (int) ($tagH / 2), $this->whiteOver($tagX + (int) ($tagW / 2), $tagY + (int) ($tagH / 2), 0.18));
        $this->text($tag, 'bold', $tagSize, $W - $PAD - $tagW + 22 * self::S, $top + 49 * self::S, $white);
        $salonSize = $this->fit($company->name, 'bold', 38 * self::S, $W - $PAD - $tagW - 30 * self::S - $x);
        $this->text($company->name, 'bold', $salonSize, $x, $top + 54 * self::S, $white);

        // Monto
        $amount = $setting->money($card->amount);
        $y = $top + 200 * self::S;
        $this->text($amount, 'bold', $this->fit($amount, 'bold', 104 * self::S, $W - $PAD * 2), $PAD, $y, $white);

        // Para / De y mensaje (dejan lugar al QR)
        $qrSize = 190 * self::S;
        $textW = $W - $PAD * 2 - $qrSize - 50 * self::S;
        $y += 10 * self::S;
        foreach (array_filter([
            $card->recipient_name ? 'Para: ' . $card->recipient_name : null,
            $card->sender_name ? 'De: ' . $card->sender_name : null,
        ]) as $line) {
            $y += 46 * self::S;
            $this->text($this->wrap($line, 'regular', 31 * self::S, $textW, 1)[0], 'regular', 31 * self::S, $PAD, $y, $white);
        }
        if ($card->message) {
            foreach ($this->wrap('“' . $card->message . '”', 'italic', 26 * self::S, $textW, 2) as $line) {
                $y += 38 * self::S;
                $this->text($line, 'italic', 26 * self::S, $PAD, $y, $this->color(255, 255, 255, 0.92));
            }
        }

        // Abajo: código y vencimiento; a la derecha, el QR en placa blanca.
        $qx = $W - $PAD - $qrSize;
        $qy = $H - $PAD - $qrSize;
        $this->roundRect($qx - 12 * self::S, $qy - 12 * self::S, $qrSize + 24 * self::S, $qrSize + 24 * self::S, 18 * self::S, $white);
        $qr = imagecreatefromstring($this->qr->png($card->code, 400));
        imagecopyresized($this->img, $qr, $qx, $qy, 0, 0, $qrSize, $qrSize, imagesx($qr), imagesy($qr));

        $this->text($card->code, 'mono', 42 * self::S, $PAD, $H - $PAD - 42 * self::S, $white);
        $expires = $card->expires_on ? 'Válida hasta ' . $card->expires_on->format('d/m/Y') : 'Sin vencimiento';
        $this->text($expires, 'regular', 25 * self::S, $PAD, $H - $PAD, $this->color(255, 255, 255, 0.95));

        // Reducir al tamaño final (suaviza) y exportar.
        $out = imagecreatetruecolor(self::WIDTH, self::HEIGHT);
        imagecopyresampled($out, $this->img, 0, 0, 0, 0, self::WIDTH, self::HEIGHT, $W, $H);
        ob_start();
        imagejpeg($out, null, $quality);

        return (string) ob_get_clean();
    }

    // ---- Dibujo ----

    /** Degradado de la marca (#A85585 → #6d2f55), brillo arriba a la derecha y círculo abajo. */
    protected function background(int $W, int $H): void
    {
        [$r1, $g1, $b1] = [168, 85, 133];
        [$r2, $g2, $b2] = [109, 47, 85];
        // Líneas perpendiculares a la diagonal: x·W + y·H = c.
        $max = $W * $W + $H * $H;
        $step = $W / 2;
        imagesetthickness($this->img, 3);
        for ($c = 0; $c <= $max + $W; $c += $step) {
            $t = min(1, $c / $max);
            $col = imagecolorallocate($this->img, (int) ($r1 + ($r2 - $r1) * $t), (int) ($g1 + ($g2 - $g1) * $t), (int) ($b1 + ($b2 - $b1) * $t));
            imageline($this->img, (int) ($c / $W), 0, (int) (($c - $H * $H) / $W), $H, $col);
        }
        imagesetthickness($this->img, 1);

        // Brillo: círculos concéntricos casi transparentes que se suman hacia el centro.
        $cx = (int) ($W * 0.85);
        $cy = (int) ($H * 0.15);
        $R = (int) ($W * 0.45);
        for ($i = 0; $i < 28; $i++) {
            $r = (int) ($R * (1 - $i / 28));
            imagefilledellipse($this->img, $cx, $cy, $r * 2, $r * 2, imagecolorallocatealpha($this->img, 255, 255, 255, 126));
        }

        $r = 230 * self::S;
        imagefilledellipse($this->img, $W - 40 * self::S, $H - 40 * self::S, $r * 2, $r * 2, $this->color(255, 255, 255, 0.08));
    }

    /** Color con opacidad (0–1). */
    protected function color(int $r, int $g, int $b, float $opacity = 1.0): int
    {
        return imagecolorallocatealpha($this->img, $r, $g, $b, (int) round(127 * (1 - $opacity)));
    }

    /**
     * Blanco con opacidad, ya mezclado con el fondo en ($x, $y): un color sólido.
     * Las piezas de roundRect se tocan en los bordes y, con transparencia, se verían líneas.
     */
    protected function whiteOver(int $x, int $y, float $opacity): int
    {
        $c = imagecolorsforindex($this->img, imagecolorat($this->img, $x, $y));
        $mix = fn (int $v) => (int) round($v + (255 - $v) * $opacity);

        return imagecolorallocate($this->img, $mix($c['red']), $mix($c['green']), $mix($c['blue']));
    }

    protected function roundRect(int $x, int $y, int $w, int $h, int $r, int $color): void
    {
        $r = min($r, (int) ($h / 2), (int) ($w / 2));
        imagefilledrectangle($this->img, $x + $r, $y, $x + $w - $r - 1, $y + $h - 1, $color);
        imagefilledrectangle($this->img, $x, $y + $r, $x + $r - 1, $y + $h - $r - 1, $color);
        imagefilledrectangle($this->img, $x + $w - $r, $y + $r, $x + $w - 1, $y + $h - $r - 1, $color);
        // Cuartos de círculo en cada esquina. Usar solo con colores sólidos (ver whiteOver).
        imagefilledarc($this->img, $x + $r, $y + $r, $r * 2, $r * 2, 180, 270, $color, IMG_ARC_PIE);
        imagefilledarc($this->img, $x + $w - $r - 1, $y + $r, $r * 2, $r * 2, 270, 360, $color, IMG_ARC_PIE);
        imagefilledarc($this->img, $x + $r, $y + $h - $r - 1, $r * 2, $r * 2, 90, 180, $color, IMG_ARC_PIE);
        imagefilledarc($this->img, $x + $w - $r - 1, $y + $h - $r - 1, $r * 2, $r * 2, 0, 90, $color, IMG_ARC_PIE);
    }

    // ---- Texto ----

    protected function font(string $style): string
    {
        return resource_path('fonts/' . match ($style) {
            'bold'   => 'DejaVuSans-Bold.ttf',
            'italic' => 'DejaVuSans-Oblique.ttf',
            'mono'   => 'DejaVuSansMono-Bold.ttf',
            default  => 'DejaVuSans.ttf',
        });
    }

    /** GD mide la letra en puntos (96 ppp): $px píxeles = $px × 0,75 puntos. */
    protected function points(int $px): float
    {
        return $px * 0.75;
    }

    /** Escribe con la línea base en $y. */
    protected function text(string $text, string $style, int $px, int $x, int $y, int $color): void
    {
        imagettftext($this->img, $this->points($px), 0, $x, $y, $color, $this->font($style), $text);
    }

    protected function width(string $text, string $style, int $px): int
    {
        $box = imagettfbbox($this->points($px), 0, $this->font($style), $text);

        return (int) abs($box[2] - $box[0]);
    }

    /** Achica la letra hasta que el texto entre en $maxWidth. */
    protected function fit(string $text, string $style, int $px, int $maxWidth): int
    {
        while ($px > 16 * self::S && $this->width($text, $style, $px) > $maxWidth) {
            $px -= 2 * self::S;
        }

        return $px;
    }

    /** Corta en líneas que entren en $maxWidth (máximo $maxLines; la última con «…»). */
    protected function wrap(string $text, string $style, int $px, int $maxWidth, int $maxLines): array
    {
        $lines = [];
        $line = '';
        foreach (preg_split('/\s+/u', trim($text)) as $word) {
            $test = $line === '' ? $word : $line . ' ' . $word;
            if ($line !== '' && $this->width($test, $style, $px) > $maxWidth) {
                $lines[] = $line;
                $line = $word;
            } else {
                $line = $test;
            }
        }
        if ($line !== '') {
            $lines[] = $line;
        }
        $cut = count($lines) > $maxLines;
        $lines = array_slice($lines, 0, $maxLines) ?: [''];
        $last = array_key_last($lines);
        // Una sola palabra más ancha que el espacio, o texto que sobra: se recorta con «…».
        if ($cut || $this->width($lines[$last], $style, $px) > $maxWidth) {
            while (mb_strlen($lines[$last]) > 1 && $this->width($lines[$last] . '…', $style, $px) > $maxWidth) {
                $lines[$last] = mb_substr($lines[$last], 0, -1);
            }
            $lines[$last] = rtrim($lines[$last]) . '…';
        }

        return $lines;
    }

    /** Logo del salón como imagen GD (PNG, JPG, WEBP o GIF). SVG o archivo dañado: null. */
    protected function logo(?string $path): ?GdImage
    {
        $disk = Storage::disk('public');
        if (!$path || !$disk->exists($path) || $disk->size($path) > 2.5 * 1024 * 1024) {
            return null;
        }
        $img = @imagecreatefromstring($disk->get($path));

        return $img ?: null;
    }
}
