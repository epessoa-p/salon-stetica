<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Una fila creada por un lote de prueba (column_name null) o el cambio de una columna numérica. */
class DemoBatchRecord extends Model
{
    public $timestamps = false;

    protected $fillable = ['demo_batch_id', 'table_name', 'record_id', 'column_name', 'delta'];
}
