<?php

namespace App\Services\DemoData;

use App\Models\DemoBatch;
use App\Models\DemoBatchRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Event;

/**
 * Anota lo que hace un lote de datos de prueba mientras se genera, escuchando
 * los eventos de Eloquent:
 *  - cada fila creada (para borrarla después);
 *  - cuánto cambió cada columna numérica de una fila que ya existía (el stock
 *    de un producto, su costo…), para restarlo al borrar el lote.
 *
 * Los servicios del sistema (ventas, stock, caja, comisiones…) escriben con
 * Eloquent; las pocas escrituras directas solo tocan filas que el propio lote
 * creó (p. ej. ligar la cita a su venta), que igual se borran.
 */
class BatchRecorder
{
    protected static bool $listening = false;

    protected bool $on = false;

    /** @var array<string, array{0: string, 1: int}> "tabla:id" => [tabla, id], en orden de creación. */
    protected array $created = [];

    /** @var array<string, float> "tabla|id|columna" => delta. */
    protected array $deltas = [];

    /** Columnas que no se revierten aunque cambien. */
    protected const SKIP = ['created_at', 'updated_at', 'deleted_at'];

    public function start(): void
    {
        $this->created = [];
        $this->deltas = [];
        $this->on = true;
        // Los oyentes buscan esta misma instancia en el contenedor.
        app()->instance(self::class, $this);

        if (!static::$listening) {
            static::$listening = true;
            Event::listen('eloquent.created: *', fn (string $event, array $payload) => app(self::class)->onCreated($payload[0] ?? null));
            Event::listen('eloquent.updated: *', fn (string $event, array $payload) => app(self::class)->onUpdated($payload[0] ?? null));
        }
    }

    public function stop(): void
    {
        $this->on = false;
    }

    /** Punto al que volver si una operación falla y se deshace (su transacción ya revirtió las filas). */
    public function mark(): array
    {
        return [count($this->created), $this->deltas];
    }

    public function rollbackTo(array $mark): void
    {
        [$count, $deltas] = $mark;
        $this->created = array_slice($this->created, 0, $count, true);
        $this->deltas = $deltas;
    }

    public function onCreated(?Model $model): void
    {
        if (!$this->on || !$model || $this->ignored($model) || $model->getKey() === null) {
            return;
        }
        $this->created[$model->getTable() . ':' . $model->getKey()] = [$model->getTable(), (int) $model->getKey()];
    }

    public function onUpdated(?Model $model): void
    {
        if (!$this->on || !$model || $this->ignored($model)) {
            return;
        }
        $table = $model->getTable();
        $id = $model->getKey();
        // Las filas creadas por el lote se borran enteras: sus cambios no importan.
        if ($id === null || isset($this->created[$table . ':' . $id])) {
            return;
        }

        foreach ($model->getChanges() as $column => $new) {
            if (in_array($column, self::SKIP, true) || str_ends_with($column, '_id')) {
                continue;
            }
            $old = $model->getOriginal($column);
            if (!is_numeric($old) || !is_numeric($new)) {
                continue;
            }
            $key = $table . '|' . $id . '|' . $column;
            $this->deltas[$key] = round(($this->deltas[$key] ?? 0) + (float) $new - (float) $old, 4);
        }
    }

    /** Guarda lo anotado en demo_batch_records. Devuelve cuántas filas creó el lote. */
    public function persist(DemoBatch $batch): int
    {
        $rows = [];
        foreach ($this->created as [$table, $id]) {
            $rows[] = ['demo_batch_id' => $batch->id, 'table_name' => $table, 'record_id' => $id, 'column_name' => null, 'delta' => null];
        }
        foreach ($this->deltas as $key => $delta) {
            if (abs($delta) < 0.00001) {
                continue;
            }
            [$table, $id, $column] = explode('|', $key);
            $rows[] = ['demo_batch_id' => $batch->id, 'table_name' => $table, 'record_id' => (int) $id, 'column_name' => $column, 'delta' => $delta];
        }
        foreach (array_chunk($rows, 500) as $chunk) {
            DemoBatchRecord::insert($chunk);
        }

        return count($this->created);
    }

    protected function ignored(Model $model): bool
    {
        return $model instanceof DemoBatch || $model instanceof DemoBatchRecord;
    }
}
