<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Lote de gift cards impresas por adelantado: todas con el mismo monto. Nacen
 * «Sin activar» (no sirven ni mueven dinero) y se activan una por una al
 * venderlas o regalarlas; la vigencia corre desde ese día.
 */
class GiftCardBatch extends Model
{
    use BelongsToCompany;

    /** Máximo de tarjetas por lote. */
    public const MAX_QUANTITY = 200;

    protected $fillable = ['company_id', 'name', 'quantity', 'amount', 'expiry_months', 'created_by'];

    protected $casts = [
        'amount'        => 'decimal:2',
        'quantity'      => 'integer',
        'expiry_months' => 'integer',
    ];

    public function cards(): HasMany
    {
        return $this->hasMany(GiftCard::class, 'batch_id')->orderBy('id');
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Texto de vigencia para imprimir (todavía no hay fecha). */
    public function validityText(): string
    {
        return $this->expiry_months
            ? 'Válida ' . $this->expiry_months . ($this->expiry_months === 1 ? ' mes' : ' meses') . ' desde su compra'
            : 'Sin vencimiento';
    }
}
