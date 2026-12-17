<?php

namespace App\Services\DemoData;

use App\Models\DemoBatch;
use DomainException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Borra un lote de datos de prueba: resta los cambios que hizo en filas que ya
 * existían (stock, costos…) y borra las filas que creó, de la última a la
 * primera (así los hijos se van antes que sus padres).
 *
 * Si algo real depende de lo generado (p. ej. una venta hecha a mano a un
 * cliente de prueba), la base lo impide y no se borra nada.
 */
class BatchEraser
{
    /** @return int Filas borradas. @throws DomainException */
    public function erase(DemoBatch $batch): int
    {
        try {
            return DB::transaction(function () use ($batch) {
                $records = $batch->records()->orderByDesc('id')->get();

                foreach ($records->whereNotNull('column_name') as $r) {
                    $column = '`' . str_replace('`', '', $r->column_name) . '`';
                    DB::table($r->table_name)->where('id', $r->record_id)
                        ->update([$r->column_name => DB::raw("$column - " . (float) $r->delta)]);
                }

                // De la última fila creada a la primera, agrupando las seguidas de una misma tabla.
                $deleted = 0;
                $table = null;
                $ids = [];
                $flush = function () use (&$table, &$ids, &$deleted) {
                    foreach (array_chunk($ids, 500) as $chunk) {
                        $deleted += DB::table($table)->whereIn('id', $chunk)->delete();
                    }
                    $ids = [];
                };
                foreach ($records->whereNull('column_name') as $r) {
                    if ($table !== null && $table !== $r->table_name) {
                        $flush();
                    }
                    $table = $r->table_name;
                    $ids[] = $r->record_id;
                }
                if ($ids) {
                    $flush();
                }

                $batch->records()->delete();
                $batch->delete();

                return $deleted;
            });
        } catch (QueryException $e) {
            if (str_contains($e->getMessage(), 'foreign key constraint')) {
                throw new DomainException('No se puede borrar: hay registros hechos a mano que usan datos de este lote (por ejemplo, una venta a un cliente de prueba). Bórralos primero.');
            }
            throw $e;
        }
    }
}
