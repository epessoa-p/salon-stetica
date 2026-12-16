<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SubscriptionPayment extends Model
{
    use HasFactory;

    protected $fillable = [
        'subscription_id', 'company_id', 'amount', 'currency', 'method', 'reference',
        'proof', 'period_start', 'period_end', 'status', 'paid_at', 'confirmed_by',
        'confirmed_at', 'created_by', 'notes',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'period_start' => 'date',
        'period_end' => 'date',
        'paid_at' => 'datetime',
        'confirmed_at' => 'datetime',
    ];

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /** Se le puede cambiar el periodo: confirmado y con periodo registrado. */
    public function periodEditable(): bool
    {
        return $this->status === 'confirmed' && $this->period_start && $this->period_end;
    }

    /**
     * Datos para el modal «Cambiar periodo» (los lee su JS desde los data-* del botón).
     *
     * @param  \Illuminate\Support\Collection|null  $payments  Pagos de la suscripción ya cargados (evita otra consulta).
     */
    public function periodData(Subscription $subscription, $payments = null): array
    {
        $payments ??= $subscription->payments()->get();
        $later = $payments->filter(fn (self $p) => $p->id !== $this->id && $p->status === 'confirmed'
            && $p->period_start && $p->period_start->gte($this->period_end))->count();

        return [
            'period-action' => route('subscription-payments.period', $this),
            'start'   => $this->period_start->toDateString(),
            'end'     => $this->period_end->toDateString(),
            'paid'    => ($this->paid_at ?? $this->confirmed_at ?? $this->created_at)?->toDateString(),
            'days'    => (int) ($subscription->plan->billing_days ?? 30),
            'sub-end' => ($subscription->effectiveEndsAt() ?? $this->period_end)->toDateString(),
            'today'   => now()->toDateString(),
            'later'   => $later,
            'summary' => 'Pago del ' . optional($this->paid_at)->format('d/m/Y') . ' · ' . number_format((float) $this->amount, 2) . ' ' . $this->currency
                . ' · hoy cubre ' . $this->period_start->format('d/m/Y') . ' → ' . $this->period_end->format('d/m/Y')
                . ' (' . (int) $this->period_start->diffInDays($this->period_end) . ' días)',
        ];
    }
}
