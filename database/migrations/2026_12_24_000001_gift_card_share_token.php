<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Enlace público de la gift card: gift_cards.share_token.
 *
 * El cambio vive en database/2026-12-24_gift_card_enlace.sql, que es el script
 * que se ejecuta a mano en producción. La migración lo reutiliza para que
 * ambos caminos no diverjan; el script es idempotente.
 */
return new class extends Migration
{
    public function up(): void
    {
        $sql = file_get_contents(database_path('2026-12-24_gift_card_enlace.sql'));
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
        DB::statement('ALTER TABLE `gift_cards` DROP INDEX IF EXISTS `gift_cards_share_token_unique`');
        DB::statement('ALTER TABLE `gift_cards` DROP COLUMN IF EXISTS `share_token`');
    }
};
