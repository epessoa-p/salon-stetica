<?php

namespace App\Http\Controllers\Api\V1;

use App\Services\Notifications;
use App\Support\BranchFilter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * La campanita en la app: avisos del salón (con `target`, la pantalla de la
 * app que los resuelve) y novedades de Glamora.
 */
class NotificationsController extends ApiController
{
    public function __construct(protected Notifications $notifications)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $company = $this->company();
        $branchId = BranchFilter::resolve($company->id, $request->input('branch_id'));
        $s = $this->notifications->summary($user, $company, $branchId);

        return response()->json([
            'alerts' => array_map(fn ($a) => [
                'key'    => $a['key'],
                'group'  => $a['group'],
                'level'  => $a['level'],
                'title'  => $a['title'],
                'detail' => $a['detail'],
                'target' => $a['target'],
                'count'  => $a['count'],
            ], $s['alerts']),
            'updates'        => $s['updates']->map(fn ($u) => $u->toCard($user))->values(),
            'unread_updates' => $s['unread'],
            'count'          => $s['count'],
        ]);
    }

    /** Marca las novedades como vistas. */
    public function seen(Request $request): JsonResponse
    {
        $this->notifications->markSeen($request->user());

        return response()->json(['ok' => true]);
    }

    /** Total del globo para la sesión (lo usa /me). */
    public static function countFor($user, $company): int
    {
        try {
            return app(Notifications::class)->count($user, $company, BranchFilter::resolve($company->id, null));
        } catch (\Throwable $e) {
            report($e);

            return 0; // un aviso que falla no debe impedir entrar a la app
        }
    }
}
