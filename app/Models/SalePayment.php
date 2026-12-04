<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Un pago de una venta (multimoneda, etapa 2).
 *
 * - kind 'pago': lo que se aplicó a la venta. amount en la moneda base (con
 *   su parte de propina en tip); tendered = lo que entregó la clienta (con el
 *   vuelto incluido). Si la forma es de otra moneda: fx_currency, fx_rate
 *   (cuánto vale 1 unidad en la base, el del día del cobro) y fx_amount /
 *   fx_tendered en esa moneda.
 * - kind 'vuelto': el vuelto que se entregó, en su forma y moneda.
 *
 * Las ventas anteriores a la etapa 2 no tienen filas: se leen como un pago
 * único en la moneda base (Sale::paymentRows()).
 */
class SalePayment extends Model
{
    use BelongsToCompany;

    public const KIND_PAYMENT = 'pago';
    public const KIND_CHANGE = 'vuelto';

    protected $fillable = [
        'company_id', 'sale_id', 'kind', 'payment_method', 'amount', 'tip', 'tendered',
        'fx_currency', 'fx_rate', 'fx_amount', 'fx_tendered', 'cash_movement_id',
    ];

    protected $casts = [
        'amount'      => 'float',
        'tip'         => 'float',
        'tendered'    => 'float',
        'fx_rate'     => 'float',
        'fx_amount'   => 'float',
        'fx_tendered' => 'float',
    ];

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    public function isChange(): bool
    {
        return $this->kind === self::KIND_CHANGE;
    }
}
