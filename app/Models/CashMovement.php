<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use DomainException;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class CashMovement extends Model
{
    use BelongsToCompany, HasFactory, SoftDeletes;

    protected $fillable = [
        'company_id', 'branch_id', 'number', 'cash_session_id', 'financial_account_id', 'type', 'amount', 'concept', 'category',
        'expense_category_id', 'movement_date', 'payment_method', 'reference', 'notes', 'supplier_id', 'personal_id', 'created_by',
        'cancelled_at', 'cancelled_by', 'cancel_reason',
        // Multimoneda: moneda real, cambio usado y monto en esa moneda (amount sigue en la base).
        'fx_currency', 'fx_rate', 'fx_amount',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'movement_date' => 'date',
        'deleted_at' => 'datetime',
        'cancelled_at' => 'datetime',
    ];

    /** ingreso | egreso */
    public const TYPES = [
        'ingreso' => 'Ingreso',
        'egreso'  => 'Gasto',
    ];

    /** Dinero que cambia de lugar dentro del negocio: no es gasto ni ingreso. */
    public const CATEGORY_TRANSFER = 'Traspaso entre cuentas';

    protected static function booted(): void
    {
        // Nunca hay dinero sin lugar: todo movimiento va a una caja abierta o a una cuenta.
        static::creating(function (self $m) {
            if (!$m->cash_session_id && !$m->financial_account_id) {
                throw new DomainException('Todo movimiento de dinero se registra en una caja abierta o en una cuenta.');
            }
            if ($m->cash_session_id) {
                $session = CashSession::whereKey($m->cash_session_id)->first();
                if (!$session || !$session->isOpen()) {
                    throw new DomainException('La caja elegida no está abierta.');
                }
                $m->company_id = $m->company_id ?: Caja::withoutGlobalScopes()->whereKey($session->cash_register_id)->value('company_id');
            }
        });

        static::created(fn (self $m) => $m->mirrorToDestination());
        static::updated(function (self $m) {
            if ($m->wasChanged('cancelled_at') && $m->cancelled_at) {
                $m->voidMirror();
            }
        });
        static::deleted(fn (self $m) => $m->voidMirror());
    }

    /**
     * Lo cobrado o pagado en caja con una forma que tiene cuenta destino (p. ej.
     * QR → BANCO) se refleja en esa cuenta al momento. El turno lo sigue mostrando
     * en «Otras formas de pago» y Finanzas no lo cuenta dos veces.
     */
    protected function mirrorToDestination(): void
    {
        if (!$this->cash_session_id || $this->financial_account_id || $this->category === self::CATEGORY_TRANSFER || (float) $this->amount <= 0) {
            return;
        }

        $account = PaymentMethod::destinationFor((int) $this->company_id, $this->payment_method);
        if (!$account) {
            return;
        }

        AccountMovement::create([
            'company_id'           => $account->company_id,
            'financial_account_id' => $account->id,
            'type'                 => 'forma_pago',
            'direction'            => $this->type === 'ingreso' ? 'in' : 'out',
            'amount'               => $this->amount,
            'concept'              => mb_substr($this->concept . ' · ' . PaymentMethod::label($this->payment_method, (int) $this->company_id), 0, 255),
            'category'             => $this->category,
            'movement_date'        => $this->movement_date ?? today(),
            'reference'            => $this->reference,
            'cash_movement_id'     => $this->id,
            'fx_currency'          => $this->fx_currency,
            'fx_rate'              => $this->fx_rate,
            'fx_amount'            => $this->fx_amount,
            'created_by'           => $this->created_by ?? auth()->id(),
        ]);
    }

    /** Si el movimiento se anula o se borra, su reflejo en la cuenta también. */
    protected function voidMirror(): void
    {
        AccountMovement::withoutGlobalScopes()->where('cash_movement_id', $this->id)
            ->where('type', 'forma_pago')->whereNull('voided_at')
            ->update(['voided_at' => now(), 'voided_by' => auth()->id()]);
    }

    public function expenseCategory(): BelongsTo
    {
        return $this->belongsTo(ExpenseCategory::class)->withTrashed();
    }

    public function isCancelled(): bool
    {
        return $this->cancelled_at !== null;
    }

    /** Sin los gastos anulados. */
    public function scopeLive($query)
    {
        return $query->whereNull('cancelled_at');
    }

    /** Gastos de un grupo de categorías; los que no tienen categoría van con los generales. */
    public function scopeInExpenseGroup($query, ?string $group)
    {
        if (!array_key_exists((string) $group, ExpenseCategory::TYPES)) {
            return $query;
        }

        $inGroup = fn ($q) => $q->withoutGlobalScopes()->inGroup($group);

        return $group === 'general'
            ? $query->where(fn ($q) => $q->whereNull('expense_category_id')->orWhereHas('expenseCategory', $inGroup))
            : $query->whereHas('expenseCategory', $inGroup);
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(FinancialAccount::class, 'financial_account_id');
    }

    public function supplierRef(): BelongsTo
    {
        return $this->belongsTo(Supplier::class, 'supplier_id');
    }

    public function personal(): BelongsTo
    {
        return $this->belongsTo(Personal::class);
    }

    /** Excluye los traspasos: lo que queda son gastos e ingresos reales. */
    public function scopeNotTransfer($query)
    {
        return $query->where(fn ($q) => $q->whereNull('category')->orWhere('category', '!=', self::CATEGORY_TRANSFER));
    }

    /** Lo creó otro módulo (venta, cobro, pago, liquidación, compra…): se anula desde allí. */
    public function isGenerated(): bool
    {
        if ($this->category === self::CATEGORY_TRANSFER || ($this->reference && str_starts_with((string) $this->concept, 'Venta '))) {
            return true;
        }

        foreach ([PayablePayment::class, ReceivablePayment::class, CommissionSettlement::class, PurchaseOrder::class, PurchaseReturn::class, GiftCard::class] as $model) {
            if ($model::withoutGlobalScopes()->where('cash_movement_id', $this->id)->exists()) {
                return true;
            }
        }

        return false;
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class)->withoutGlobalScopes();
    }

    /** Sucursal del movimiento: la anotada o la de la caja donde se registró. */
    public function branchName(): ?string
    {
        return $this->branch?->name ?? $this->session?->register?->branch?->name;
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(CashSession::class, 'cash_session_id');
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function isIncome(): bool
    {
        return $this->type === 'ingreso';
    }
}
