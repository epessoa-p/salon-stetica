<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Movimiento de una gift card. El saldo de la tarjeta es la suma de `amount`. */
class GiftCardMovement extends Model
{
    use BelongsToCompany;

    protected $fillable = ['company_id', 'gift_card_id', 'sale_id', 'type', 'amount', 'notes', 'created_by'];

    protected $casts = ['amount' => 'decimal:2'];

    /** Tipos: código => [etiqueta, clase de badge]. */
    public const TYPES = [
        'issue'   => ['Venta de la gift card', 'bg-success'],
        'courtesy' => ['Cortesía (sin cobro)', 'bg-info text-dark'],
        'use'     => ['Usada en venta', 'bg-primary'],
        'reverse' => ['Reverso por anulación', 'bg-secondary'],
        'void'    => ['Anulación', 'bg-danger'],
    ];

    public function giftCard(): BelongsTo
    {
        return $this->belongsTo(GiftCard::class);
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
