<?php

namespace App\Http\Controllers;

use App\Models\SystemUpdate;
use App\Services\Notifications;
use App\Support\BranchFilter;
use Illuminate\Http\Request;

/**
 * La campanita del encabezado: el contador (se pide después de cargar la
 * página), el panel desplegable, marcar las novedades como vistas y el
 * historial de novedades de Glamora.
 */
class NotificationController extends Controller
{
    public function __construct(protected Notifications $notifications)
    {
    }

    /** Contador del globo (JSON). */
    public function summary(Request $request)
    {
        [$user, $company, $branchId] = $this->context($request);
        $s = $this->notifications->summary($user, $company, $branchId);

        return response()->json(['count' => $s['count'], 'alerts' => count($s['alerts']), 'unread' => $s['unread']]);
    }

    /** Contenido del desplegable (HTML parcial). */
    public function panel(Request $request)
    {
        [$user, $company, $branchId] = $this->context($request);

        return view('notifications.panel', $this->notifications->summary($user, $company, $branchId) + ['user' => $user, 'company' => $company]);
    }

    /** Marca las novedades como vistas. */
    public function seen(Request $request)
    {
        $this->notifications->markSeen($request->user());

        return response()->json(['ok' => true]);
    }

    /** Historial de novedades. */
    public function history(Request $request)
    {
        $user = $request->user();
        $company = $user->getCurrentCompany();
        $kind = array_key_exists($request->input('kind'), SystemUpdate::KINDS) ? $request->input('kind') : null;

        $all = SystemUpdate::visibleTo($user, $company);
        $updates = $kind ? $all->where('kind', $kind)->values() : $all;
        // Se calcula antes de marcarlas: así las no leídas se resaltan esta vez.
        $unreadIds = $all->filter(fn ($u) => $u->isUnreadFor($user))->pluck('id')->all();
        if ($unreadIds) {
            $this->notifications->markSeen($user);
        }

        return view('notifications.history', [
            'groups'    => $updates->groupBy(fn ($u) => $u->published_at->format('Y-m')),
            'unreadIds' => $unreadIds,
            'kind'      => $kind,
            'counts'    => $all->countBy('kind'),
            'total'     => $all->count(),
        ]);
    }

    protected function context(Request $request): array
    {
        $user = $request->user();
        $company = $user->getCurrentCompany();
        $branchId = $company ? BranchFilter::current($request, $company->id) : null;

        return [$user, $company, $branchId];
    }
}
