<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Un lote de datos de prueba generado en una empresa demo. Sus registros
 * (DemoBatchRecord) dicen qué filas creó y qué saldos cambió, para borrarlo.
 */
class DemoBatch extends Model
{
    protected $fillable = ['company_id', 'date_from', 'date_to', 'options', 'summary', 'records_count', 'created_by'];

    protected $casts = [
        'date_from' => 'date',
        'date_to'   => 'date',
        'options'   => 'array',
        'summary'   => 'array',
    ];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function records(): HasMany
    {
        return $this->hasMany(DemoBatchRecord::class);
    }
}
