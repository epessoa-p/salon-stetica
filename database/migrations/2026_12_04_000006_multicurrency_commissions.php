<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Multimoneda, etapa 4: comisiones en la moneda del cobro.
 *
 * El cambio vive en database/2026-12-04_multimoneda_4_comisiones.sql, que es el
 * script que se ejecuta a mano en producción. La migración lo reutiliza para
 * que ambos caminos no diverjan; el script es idempotente.
 */
return new class extends Migration
{
    public function up(): void
    {
        $sql = file_get_contents(database_path('2026-12-04_multimoneda_4_comisiones.sql'));

        // Quita los comentarios de línea y separa las sentencias.
        $sql = preg_replace('/^\s*--.*$/m', '', $sql);

        foreach (preg_split('/;\s*\n/', $sql) as $statement) {
            // El registro en `migrations` es para producción: aquí lo hace el propio migrador.
            if (trim($statement) !== '' && !str_contains($statement, 'INSERT INTO `migrations`')) {
                DB::unprepared($statement);
            }
        }
    }

    public function down(): void
    {
        // Sin reverso automático: las columnas guardan la moneda de cada comisión.
    }
};
