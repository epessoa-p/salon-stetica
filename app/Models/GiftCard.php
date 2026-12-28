<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Gift card (tarjeta de regalo): dinero cobrado por adelantado que quien
 * presente el código usa para pagar, en una o varias visitas. El saldo es la
 * suma de sus movimientos; nunca se guarda un acumulado.
 */
class GiftCard extends Model
{
    use BelongsToCompany;

    protected $fillable = [
        'company_id', 'branch_id', 'batch_id', 'code', 'amount', 'recipient_name', 'recipient_phone', 'sender_name', 'message',
        'client_id', 'expires_on', 'payment_method', 'cash_movement_id', 'activated_at', 'activated_by', 'is_courtesy', 'courtesy_reason', 'voided_at', 'voided_by', 'void_reason', 'created_by',
    ];

    protected $casts = [
        'amount'     => 'decimal:2',
        'expires_on' => 'date',
        'voided_at'  => 'datetime',
        'activated_at' => 'datetime',
        'is_courtesy'  => 'boolean',
    ];

    /** Estados: código => [etiqueta, clase de badge]. */
    public const STATES = [
        'pending' => ['Sin activar', 'bg-info text-dark'],
        'active'  => ['Activa', 'bg-success'],
        'used'    => ['Agotada', 'bg-secondary'],
        'expired' => ['Vencida', 'bg-warning text-dark'],
        'voided'  => ['Anulada', 'bg-danger'],
    ];

    public function movements(): HasMany
    {
        return $this->hasMany(GiftCardMovement::class)->latest('id');
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(GiftCardBatch::class, 'batch_id');
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Carga el saldo (balance_sum) en la misma consulta. */
    public function scopeWithBalance(Builder $query): Builder
    {
        return $query->withSum(['movements as balance_sum' => fn ($q) => $q->withoutGlobalScopes()], 'amount');
    }

    public function balance(): float
    {
        $sum = array_key_exists('balance_sum', $this->attributes)
            ? $this->attributes['balance_sum']
            : GiftCardMovement::withoutGlobalScopes()->where('gift_card_id', $this->id)->sum('amount');

        return max(0, round((float) $sum, 2));
    }

    public function isExpired(): bool
    {
        return $this->expires_on !== null && $this->expires_on->lt(today());
    }

    /** De un lote y todavía sin vender ni regalar: no sirve para pagar. */
    public function isPending(): bool
    {
        return $this->batch_id !== null && $this->activated_at === null;
    }

    public function status(): string
    {
        return match (true) {
            $this->voided_at !== null => 'voided',
            $this->isPending()        => 'pending',
            $this->balance() <= 0     => 'used',
            $this->isExpired()        => 'expired',
            default                   => 'active',
        };
    }

    public function statusLabel(): string
    {
        return self::STATES[$this->status()][0];
    }

    public function statusBadge(): string
    {
        return self::STATES[$this->status()][1];
    }

    /** ¿Se puede usar para pagar? Si no, el motivo. */
    public function unusableReason(string $symbol = ''): ?string
    {
        return match ($this->status()) {
            'voided'  => "La gift card {$this->code} está anulada.",
            'pending' => "La gift card {$this->code} todavía no se activó: actívala en Gift cards al venderla o regalarla.",
            'expired' => "La gift card {$this->code} venció el " . $this->expires_on->format('d/m/Y') . '.',
            'used'    => "La gift card {$this->code} ya no tiene saldo.",
            default   => null,
        };
    }

    /** «Válida hasta el …», o la vigencia del lote si todavía no se activó. */
    public function validityText(): string
    {
        if ($this->expires_on) {
            return 'Válida hasta el ' . $this->expires_on->format('d/m/Y');
        }

        return $this->isPending() && $this->batch ? $this->batch->validityText() : 'Sin vencimiento';
    }

    /**
     * Token del enlace público (/gc/<token>), que se manda por WhatsApp para
     * que se vea la tarjeta como vista previa. Se crea la primera vez que se
     * pide; 40 letras y números al azar, imposible de adivinar.
     */
    public function shareToken(): string
    {
        if (!$this->share_token) {
            do {
                $token = \Illuminate\Support\Str::random(40);
            } while (static::withoutGlobalScopes()->where('share_token', $token)->exists());
            $this->forceFill(['share_token' => $token])->saveQuietly();
        }

        return $this->share_token;
    }

    /** Página pública de la tarjeta (sin sesión). */
    public function publicUrl(): string
    {
        return route('gift-card.public', $this->shareToken());
    }
    /** ¿Tiene canjes (usos en ventas)? Entonces ya no se puede anular. */
    public function hasUses(): bool
    {
        return GiftCardMovement::withoutGlobalScopes()->where('gift_card_id', $this->id)->where('type', 'use')->exists();
    }

    /** Normaliza lo que escribe la cajera: mayúsculas, sin espacios, con guiones donde van. */
    public static function normalizeCode(?string $code): string
    {
        $raw = preg_replace('/[^A-Z0-9]/', '', mb_strtoupper((string) $code));
        if (str_starts_with($raw, 'GC') && strlen($raw) === 10) {
            return 'GC-' . substr($raw, 2, 4) . '-' . substr($raw, 6, 4);
        }

        return $raw;
    }
}
