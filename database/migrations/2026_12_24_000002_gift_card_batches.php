<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Gift cards en lote y de cortesía: gift_card_batches y columnas en gift_cards.
 *
 * El cambio vive en database/2026-12-24_gift_card_lotes.sql, que es el script
 * que se ejecuta a mano en producción. La migración lo reutiliza para que
 * ambos caminos no diverjan; el script es idempotente.
 */
return new class extends Migration
{
    public function up(): void
    {
        $sql = file_get_contents(database_path('2026-12-24_gift_card_lotes.sql'));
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
        DB::statement('ALTER TABLE `gift_cards` DROP FOREIGN KEY IF EXISTS `gift_cards_batch_id_foreign`');
        DB::statement('ALTER TABLE `gift_cards` DROP INDEX IF EXISTS `gift_cards_batch_id_index`');
        foreach (['batch_id', 'activated_at', 'activated_by', 'is_courtesy', 'courtesy_reason'] as $col) {
            DB::statement("ALTER TABLE `gift_cards` DROP COLUMN IF EXISTS `$col`");
        }
        DB::statement('DROP TABLE IF EXISTS `gift_card_batches`');
        DB::statement("DELETE FROM `permissions` WHERE `slug` = 'gift-cards.courtesy'");
    }
};
