<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Branch extends Model
{
    use BelongsToCompany, HasFactory, SoftDeletes;

    protected $fillable = [
        'company_id',
        'warehouse_id',
        'name',
        'code',
        'phone',
        'email',
        'address',
        'manager_name',
        'active',
    ];

    protected $casts = [
        'active' => 'boolean',
        'deleted_at' => 'datetime',
    ];

    /**
     * Cada sucursal tiene siempre su propio almacén, que se crea con ella y se
     * mantiene desde ella: el nombre y la ubicación siguen a los de la sucursal.
     */
    protected static function booted(): void
    {
        static::saving(function (Branch $branch) {
            if (!$branch->ownsUsableWarehouse()) {
                $branch->warehouse_id = Warehouse::createForBranch((int) $branch->company_id, (string) $branch->name, $branch->address)->id;
            }
        });

        static::saved(function (Branch $branch) {
            if ($branch->wasChanged(['name', 'address']) || $branch->wasRecentlyCreated) {
                $branch->syncWarehouse();
            }
        });
    }

    /** ¿Su almacén existe, es de su empresa y no lo usa otra sucursal? */
    protected function ownsUsableWarehouse(): bool
    {
        if (!$this->warehouse_id) {
            return false;
        }

        $warehouse = Warehouse::withoutGlobalScopes()->whereNull('deleted_at')->find($this->warehouse_id);
        if (!$warehouse || (int) $warehouse->company_id !== (int) $this->company_id) {
            return false;
        }

        // Al crear, un almacén que ya usa otra sucursal no sirve: cada una tiene el suyo.
        // (Datos antiguos con un almacén compartido se respetan al editar.)
        return $this->exists
            || !static::withoutGlobalScopes()->whereNull('deleted_at')->where('warehouse_id', $warehouse->id)->exists();
    }

    /** Nombre, ubicación y descripción del almacén según la sucursal (si es solo suyo). */
    public function syncWarehouse(): void
    {
        $shared = static::withoutGlobalScopes()->whereNull('deleted_at')
            ->where('warehouse_id', $this->warehouse_id)->where('id', '!=', $this->id)->exists();
        if ($shared) {
            return;
        }

        Warehouse::withoutGlobalScopes()->whereKey($this->warehouse_id)->update([
            'name'        => Warehouse::nameFor($this->name),
            'location'    => $this->address,
            'description' => 'Almacén principal de ' . $this->name,
            'updated_at'  => now(),
        ]);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function cajas(): HasMany
    {
        return $this->hasMany(Caja::class);
    }

    /** Almacén principal: de ahí salen los productos que vende la sucursal. */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function personals(): HasMany
    {
        return $this->hasMany(Personal::class);
    }
}