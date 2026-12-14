<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * De la cita al cobro: la venta con que se cobró la cita (appointments.sale_id).
 *
 * El cambio vive en database/2026-12-08_cita_venta.sql, que es el script que
 * se ejecuta a mano en producción. La migración lo reutiliza para que ambos
 * caminos no diverjan; el script es idempotente.
 */
return new class extends Migration
{
    public function up(): void
    {
        $sql = file_get_contents(database_path('2026-12-08_cita_venta.sql'));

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
        DB::statement('ALTER TABLE `appointments` DROP FOREIGN KEY IF EXISTS `appointments_sale_id_foreign`');
        DB::statement('ALTER TABLE `appointments` DROP COLUMN IF EXISTS `sale_id`');
    }
};
