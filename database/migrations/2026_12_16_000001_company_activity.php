<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Actividad de las empresas: último inicio de sesión (users) y último uso por
 * empresa (company_user), para Plataforma › Empresas.
 *
 * El cambio vive en database/2026-12-16_actividad_empresas.sql, que es el
 * script que se ejecuta a mano en producción. La migración lo reutiliza para
 * que ambos caminos no diverjan; el script es idempotente.
 */
return new class extends Migration
{
    public function up(): void
    {
        $sql = file_get_contents(database_path('2026-12-16_actividad_empresas.sql'));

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
        DB::statement('ALTER TABLE `company_user` DROP INDEX IF EXISTS `company_user_company_last_seen_index`');
        DB::statement('ALTER TABLE `company_user` DROP COLUMN IF EXISTS `last_seen_at`');
        DB::statement('ALTER TABLE `company_user` DROP COLUMN IF EXISTS `last_seen_via`');
        DB::statement('ALTER TABLE `users` DROP COLUMN IF EXISTS `last_login_at`');
        DB::statement('ALTER TABLE `users` DROP COLUMN IF EXISTS `last_login_via`');
    }
};
