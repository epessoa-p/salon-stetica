<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Registra cuándo entra y usa Glamora cada usuario, para que el super admin
 * vea la actividad de cada empresa (Plataforma › Empresas).
 *
 * - login(): último inicio de sesión (users.last_login_at / _via).
 * - seen(): último uso en una empresa (company_user.last_seen_at / _via).
 *   Escribe como mucho cada 5 minutos por usuario, empresa y canal.
 *
 * Nunca interrumpe la petición: si algo falla, solo se anota en el log.
 */
class Activity
{
    public const SEEN_EVERY_SECONDS = 300;

    public static function login(User $user, string $via): void
    {
        if ($user->is_super_admin) {
            return;
        }
        try {
            DB::table('users')->where('id', $user->id)->update(['last_login_at' => now(), 'last_login_via' => $via]);
        } catch (\Throwable $e) {
            Log::warning('No se pudo registrar el inicio de sesión', ['user' => $user->id, 'message' => $e->getMessage()]);
        }
    }

    public static function seen(User $user, ?int $companyId, string $via): void
    {
        if (!$companyId || $user->is_super_admin) {
            return;
        }
        try {
            // Cache::add solo guarda si no existe: una escritura cada 5 minutos como mucho.
            if (!Cache::add("activity.seen.{$user->id}.{$companyId}.{$via}", 1, self::SEEN_EVERY_SECONDS)) {
                return;
            }
            DB::table('company_user')->where('user_id', $user->id)->where('company_id', $companyId)
                ->update(['last_seen_at' => now(), 'last_seen_via' => $via]);
        } catch (\Throwable $e) {
            Log::warning('No se pudo registrar la actividad', ['user' => $user->id, 'company' => $companyId, 'message' => $e->getMessage()]);
        }
    }
}
