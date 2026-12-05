<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Validation\Rule;

/** Cuenta de la empresa (caja chica, banco…). Su saldo es la suma de sus movimientos. */
class FinancialAccount extends Model
{
    use BelongsToCompany, SoftDeletes;

    protected $fillable = [
        'company_id', 'branch_id', 'name', 'type', 'currency', 'bank_name', 'account_number', 'notes', 'active', 'created_by',
    ];

    protected static function booted(): void
    {
        // Moneda: null = la base. Con movimientos queda fija: el saldo está en esa moneda.
        static::saving(function (self $account) {
            if ($account->company_id) {
                $account->currency = CompanySetting::normalizeCurrency((int) $account->company_id, $account->currency);
            }
            if ($account->exists && $account->isDirty('currency') && $account->movements()->exists()) {
                $account->currency = $account->getOriginal('currency');
            }
        });
    }

    protected $casts = [
        'active' => 'boolean',
    ];

    public const TYPES = [
        'capital'    => 'Capital',
        'caja_chica' => 'Caja chica',
        'banco'      => 'Banco',
        'billetera'  => 'Billetera digital',
        'otra'       => 'Otra',
    ];

    public const ICONS = [
        'capital'    => 'bi-safe',
        'caja_chica' => 'bi-piggy-bank',
        'banco'      => 'bi-bank',
        'billetera'  => 'bi-phone',
        'otra'       => 'bi-wallet2',
    ];

    /** Validación de los datos de la cuenta, compartida por la web y la API. */
    public static function rules(int $companyId, ?int $ignoreId = null): array
    {
        return [
            'name'           => ['required', 'string', 'max:120', Rule::unique('financial_accounts', 'name')->where('company_id', $companyId)->whereNull('deleted_at')->ignore($ignoreId)],
            'type'           => ['required', Rule::in(array_keys(self::TYPES))],
            'bank_name'      => ['nullable', 'string', 'max:120'],
            'account_number' => ['nullable', 'string', 'max:60'],
            'notes'          => ['nullable', 'string', 'max:255'],
            // Moneda de la cuenta: la base o una de las que acepta el salón.
            'currency'       => ['nullable', Rule::in(array_keys(CompanySetting::current($companyId)->acceptedCurrencies()))],
        ];
    }

    public static function messages(): array
    {
        return ['name.required' => 'Escribe el nombre de la cuenta.', 'name.unique' => 'Ya existe una cuenta con ese nombre.', 'currency.in' => 'Elige una moneda que acepte el salón.'];
    }

    /** Nombre en mayúsculas; el banco y el número aplican a bancos y billeteras. */
    public static function clean(array $data): array
    {
        $data['name'] = mb_strtoupper(trim($data['name']));
        if (!in_array($data['type'], ['banco', 'billetera'], true)) {
            $data['bank_name'] = null;
            $data['account_number'] = null;
        }

        return $data;
    }

    public function movements(): HasMany
    {
        return $this->hasMany(AccountMovement::class);
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? $this->type;
    }

    public function icon(): string
    {
        return self::ICONS[$this->type] ?? 'bi-wallet2';
    }

    public function balance(): float
    {
        return round((float) $this->movements()->whereNull('voided_at')
            ->selectRaw("COALESCE(SUM(CASE WHEN direction = 'in' THEN amount ELSE -amount END), 0) as saldo")
            ->value('saldo'), 2);
    }

    /**
     * Saldo en la moneda de la cuenta: en una cuenta en otra moneda, la suma de
     * lo que entró y salió en esa moneda (fx_amount); en la base, como balance().
     */
    public function balanceInCurrency(): float
    {
        if (!$this->currency) {
            return $this->balance();
        }

        return round((float) $this->movements()->whereNull('voided_at')
            ->selectRaw("COALESCE(SUM(CASE WHEN direction = 'in' THEN COALESCE(fx_amount, 0) ELSE -COALESCE(fx_amount, 0) END), 0) as saldo")
            ->value('saldo'), 2);
    }

    /** Agrega el saldo como columnas `saldo` (en la base) y `saldo_fx` (en su moneda), para listados sin una consulta por cuenta. */
    public function scopeWithBalance(Builder $query): Builder
    {
        return $query->addSelect([
            'saldo' => AccountMovement::query()
                ->withoutGlobalScopes()
                ->selectRaw("COALESCE(SUM(CASE WHEN direction = 'in' THEN amount ELSE -amount END), 0)")
                ->whereColumn('financial_account_id', 'financial_accounts.id')
                ->whereNull('voided_at'),
            'saldo_fx' => AccountMovement::query()
                ->withoutGlobalScopes()
                ->selectRaw("COALESCE(SUM(CASE WHEN direction = 'in' THEN COALESCE(fx_amount, 0) ELSE -COALESCE(fx_amount, 0) END), 0)")
                ->whereColumn('financial_account_id', 'financial_accounts.id')
                ->whereNull('voided_at'),
        ]);
    }

    /** Saldo para mostrar: en su moneda (si es de otra) — usa la columna del listado si viene. */
    public function shownBalance(): float
    {
        if ($this->currency) {
            return isset($this->attributes['saldo_fx']) ? round((float) $this->attributes['saldo_fx'], 2) : $this->balanceInCurrency();
        }

        return isset($this->attributes['saldo']) ? round((float) $this->attributes['saldo'], 2) : $this->balance();
    }

    /** Símbolo de la moneda de la cuenta. */
    public function symbol(): string
    {
        return CompanySetting::current((int) $this->company_id)->symbolFor($this->currency);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }
}
