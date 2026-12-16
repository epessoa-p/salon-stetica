<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Campanita de notificaciones: novedades de Glamora (system_updates), hasta
 * cuándo las vio cada usuario y los grupos de avisos apagados por salón.
 *
 * El cambio vive en database/2026-12-14_notificaciones.sql, que es el script
 * que se ejecuta a mano en producción. La migración lo reutiliza para que
 * ambos caminos no diverjan; el script es idempotente.
 */
return new class extends Migration
{
    public function up(): void
    {
        $sql = file_get_contents(database_path('2026-12-14_notificaciones.sql'));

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
        DB::statement('DROP TABLE IF EXISTS `system_updates`');
        DB::statement('ALTER TABLE `users` DROP COLUMN IF EXISTS `updates_seen_at`');
        DB::statement('ALTER TABLE `company_settings` DROP COLUMN IF EXISTS `notification_groups`');
    }
};
