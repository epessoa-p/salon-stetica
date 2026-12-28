<?php

namespace App\Http\Controllers;

use App\Models\CompanySetting;
use App\Models\GiftCard;
use App\Services\GiftCardImage;
use App\Support\Tenancy;
use Illuminate\Support\Facades\Storage;

/**
 * Página pública de una gift card (sin sesión): el enlace que va en el
 * mensaje de WhatsApp. Sus etiquetas Open Graph hacen que WhatsApp muestre la
 * tarjeta como vista previa. Se entra solo con el token largo; si la gift card
 * ya no se puede usar (anulada, agotada o vencida) no muestra sus datos.
 */
class PublicGiftCardController extends Controller
{
    public function show(string $token)
    {
        $card = $this->find($token);
        $active = $card && $card->status() === 'active';
        $withImage = $active && GiftCardImage::available();
        $company = $card?->company;

        $response = response()->view('public.gift_card', [
            'card'    => $active ? $card : null,
            'company' => $company,
            'setting' => $card ? CompanySetting::current($card->company_id) : null,
            'logoUrl' => $company && $company->logo && Storage::disk('public')->exists($company->logo) ? asset('storage/' . $company->logo) : null,
            'image'   => $withImage ? route('gift-card.public.image', ['token' => $token, 'v' => $this->version($card)]) : null,
        ], $card ? ($active ? 200 : 410) : 404);

        return $this->private($response);
    }

    /** JPG de la tarjeta (og:image). */
    public function image(string $token, GiftCardImage $image)
    {
        $card = $this->find($token);
        abort_unless($card && $card->status() === 'active' && GiftCardImage::available(), 404);

        return $this->private(response($image->jpeg($card), 200, [
            'Content-Type'  => 'image/jpeg',
            'Cache-Control' => 'public, max-age=600',
        ]));
    }

    protected function find(string $token): ?GiftCard
    {
        $card = GiftCard::withoutGlobalScopes()->where('share_token', $token)->first();
        if ($card) {
            // Hora del salón: el vencimiento se juzga con su fecha.
            app(Tenancy::class)->set($card->company_id);
        }

        return $card;
    }

    /** Cambia si cambia lo que se dibuja: WhatsApp y el navegador no muestran una imagen vieja. */
    protected function version(GiftCard $card): string
    {
        return substr(md5($card->updated_at . '|' . $card->company->logo . '|' . $card->company->name), 0, 10);
    }

    /** Fuera de los buscadores y sin pasar el enlace a otros sitios. */
    protected function private($response)
    {
        return $response->header('X-Robots-Tag', 'noindex, nofollow')->header('Referrer-Policy', 'no-referrer');
    }
}
