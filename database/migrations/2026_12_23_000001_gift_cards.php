<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Gift cards: tablas gift_cards y gift_card_movements, lo pagado con gift
 * card en sales, preferencias del salón y permisos.
 *
 * El cambio vive en database/2026-12-23_gift_cards.sql, que es el script que
 * se ejecuta a mano en producción. La migración lo reutiliza para que ambos
 * caminos no diverjan; el script es idempotente.
 */
return new class extends Migration
{
    public function up(): void
    {
        $sql = file_get_contents(database_path('2026-12-23_gift_cards.sql'));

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
        // Sin reverso automático: guarda dinero cobrado y saldos de clientes.
    }
};
