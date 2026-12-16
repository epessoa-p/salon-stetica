<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\CashSession;
use App\Models\Client;
use App\Models\Company;
use App\Models\CompanySetting;
use App\Models\ExchangeRate;
use App\Models\Payable;
use App\Models\Product;
use App\Models\Receivable;
use App\Models\SystemUpdate;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * La campanita: avisos del salón y novedades de Glamora.
 *
 * Avisos: se calculan en el momento (no se guardan). Cada uno exige el
 * módulo en el plan, el permiso del usuario y que el salón tenga encendido
 * su grupo (Preferencias). Desaparecen solos cuando se resuelve el problema.
 *
 * Cada aviso: key, group, level (danger|warning|info), icon, title, detail,
 * url (web), target (pantalla de la app) y count.
 */
class Notifications
{
    /** Segundos que se reutiliza el cálculo de avisos de un usuario. */
    public const CACHE_SECONDS = 60;

    /** Avisos + novedades para la campanita. */
    public function summary(User $user, ?Company $company, ?int $branchId = null): array
    {
        $alerts = $company ? $this->alerts($user, $company, $branchId) : [];
        $updates = SystemUpdate::visibleTo($user, $company);
        $unread = $updates->filter(fn (SystemUpdate $u) => $u->isUnreadFor($user))->count();

        return [
            'alerts'  => $alerts,
            'updates' => $updates,
            'unread'  => $unread,
            'count'   => count($alerts) + $unread,
        ];
    }

    /** Total para el globo de la campanita. */
    public function count(User $user, ?Company $company, ?int $branchId = null): int
    {
        return $this->summary($user, $company, $branchId)['count'];
    }

    /** Marca como vistas todas las novedades publicadas hasta ahora. */
    public function markSeen(User $user): void
    {
        $user->forceFill(['updates_seen_at' => now()])->save();
    }

    /** Avisos del salón (en caché por un minuto, por usuario, salón y sucursal). */
    public function alerts(User $user, Company $company, ?int $branchId = null): array
    {
        $key = static::cacheKey($user, $company, $branchId);

        return Cache::remember($key, self::CACHE_SECONDS, fn () => $this->compute($user, $company, $branchId));
    }

    /** Clave de caché: cambia sola cuando el salón guarda sus Preferencias (grupos encendidos). */
    public static function cacheKey(User $user, Company $company, ?int $branchId = null): string
    {
        $version = CompanySetting::current($company->id)->updated_at?->timestamp ?? 0;

        return "notif.alerts.{$user->id}.{$company->id}." . ($branchId ?? 0) . ".$version";
    }

    protected function compute(User $user, Company $company, ?int $branchId): array
    {
        $setting = CompanySetting::current($company->id);
        // Los permisos se leen una vez (cada consulta suelta va a la base).
        $perms = $user->is_super_admin ? [] : $company->getPermissionsForUser($user);
        $has = fn (string $perm) => $user->is_super_admin || in_array($perm, $perms, true);
        $can = fn (string $perm, ?string $feature = null) => (!$feature || $company->planAllows($feature)) && $has($perm);
        $on = fn (string $group) => $setting->notificationGroupOn($group);

        $alerts = [];
        $add = function (array $a) use (&$alerts) {
            $alerts[] = $a + ['detail' => null, 'url' => null, 'target' => null, 'count' => 1];
        };

        // ───── Stock ─────
        if ($on('stock') && $can('stock.view', 'inventory')) {
            $low = Product::withoutGlobalScopes()->where('company_id', $company->id)->where('active', true)
                ->where('min_stock', '>', 0)->whereColumn('current_stock', '<=', 'min_stock')
                ->orderBy('current_stock')->get(['id', 'name', 'current_stock']);
            if ($low->isNotEmpty()) {
                $out = $low->filter(fn ($p) => (float) $p->current_stock <= 0)->count();
                $n = $low->count();
                $add([
                    'key' => 'stock_low', 'group' => 'stock', 'level' => $out ? 'danger' : 'warning', 'icon' => 'bi-box-seam',
                    'title' => $n === 1 ? '1 producto con stock bajo' : "$n productos con stock bajo",
                    'detail' => ($out ? ($out === 1 ? '1 agotado · ' : "$out agotados · ") : '') . $this->names($low->pluck('name')),
                    'url' => route('stock.index', ['low' => 1]), 'target' => 'stock', 'count' => $n,
                ]);
            }
        }

        // ───── Agenda y cobros ─────
        if ($on('agenda') && $can('appointments.view', 'scheduling')) {
            $branch = fn ($q) => $branchId ? $q->where('branch_id', $branchId) : $q;

            $unpaid = $branch(Appointment::withoutGlobalScopes()->where('company_id', $company->id)->unpaid()
                ->where('starts_at', '>=', now()->subDays(7)->startOfDay()))->count();
            if ($unpaid) {
                $add([
                    'key' => 'appointments_unpaid', 'group' => 'agenda', 'level' => 'warning', 'icon' => 'bi-cash-coin',
                    'title' => $unpaid === 1 ? '1 cita atendida sin cobrar' : "$unpaid citas atendidas sin cobrar",
                    'detail' => 'De los últimos 7 días.',
                    'url' => route('appointments.index', ['status' => 'sin_cobrar']), 'target' => 'agenda', 'count' => $unpaid,
                ]);
            }

            $pending = $branch(Appointment::withoutGlobalScopes()->where('company_id', $company->id)->where('status', 'pendiente')
                ->where('starts_at', '>=', now())->where('starts_at', '<', today()->addDays(2)))->count();
            if ($pending) {
                $add([
                    'key' => 'appointments_pending', 'group' => 'agenda', 'level' => 'info', 'icon' => 'bi-calendar-check',
                    'title' => $pending === 1 ? '1 cita sin confirmar' : "$pending citas sin confirmar",
                    'detail' => 'Para hoy y mañana: confírmalas con el cliente.',
                    'url' => route('appointments.index', ['status' => 'pendiente']), 'target' => 'agenda', 'count' => $pending,
                ]);
            }
        }

        // ───── Caja y dinero ─────
        if ($on('dinero')) {
            if ($can('cash.view', 'finance')) {
                $stale = CashSession::with('register')->where('status', 'open')->where('opened_at', '<', today())
                    ->whereHas('register', fn ($q) => $q->where('company_id', $company->id)
                        ->when($branchId, fn ($r) => $r->where('branch_id', $branchId)))
                    ->orderBy('opened_at')->get();
                if ($stale->isNotEmpty()) {
                    $first = $stale->first();
                    $add([
                        'key' => 'cash_stale', 'group' => 'dinero', 'level' => 'danger', 'icon' => 'bi-safe',
                        'title' => $stale->count() === 1 ? 'Una caja quedó abierta' : $stale->count() . ' cajas quedaron abiertas',
                        'detail' => ($first->register?->name ?? 'Caja') . ' está abierta desde el ' . $first->opened_at->format('d/m') . ': ciérrala para cuadrar el día.',
                        'url' => $stale->count() === 1 ? route('cash-sessions.show', $first) : route('cash-sessions.index'),
                        'target' => 'cash', 'count' => $stale->count(),
                    ]);
                }
            }

            $today = today()->toDateString();
            $balance = DB::raw('SUM(amount - paid_amount - adjusted_amount) as balance');

            if ($can('receivables.view', 'finance')) {
                $r = Receivable::withoutGlobalScopes()->where('company_id', $company->id)->where('status', 'pending')
                    ->where('due_date', '<', $today)->selectRaw('COUNT(*) as n')->addSelect($balance)->first();
                if ((int) $r->n) {
                    $add([
                        'key' => 'receivables_overdue', 'group' => 'dinero', 'level' => 'warning', 'icon' => 'bi-wallet2',
                        'title' => (int) $r->n === 1 ? '1 cuenta por cobrar vencida' : "{$r->n} cuentas por cobrar vencidas",
                        'detail' => 'Saldo: ' . $setting->money((float) $r->balance) . '.',
                        'url' => route('receivables.index', ['filter' => 'overdue']), 'target' => 'receivables', 'count' => (int) $r->n,
                    ]);
                }
            }

            if ($can('payables.view', 'finance')) {
                $base = fn () => Payable::withoutGlobalScopes()->where('company_id', $company->id)->where('status', 'pending');
                $overdue = $base()->where('due_date', '<', $today)->selectRaw('COUNT(*) as n')->addSelect($balance)->first();
                $soon = $base()->whereBetween('due_date', [$today, today()->addDays(3)->toDateString()])->count();
                if ((int) $overdue->n) {
                    $add([
                        'key' => 'payables_overdue', 'group' => 'dinero', 'level' => 'danger', 'icon' => 'bi-credit-card',
                        'title' => (int) $overdue->n === 1 ? '1 cuenta por pagar vencida' : "{$overdue->n} cuentas por pagar vencidas",
                        'detail' => 'Saldo: ' . $setting->money((float) $overdue->balance) . ($soon ? " · $soon más vence" . ($soon === 1 ? '' : 'n') . ' en 3 días.' : '.'),
                        'url' => route('payables.index', ['filter' => 'overdue']), 'target' => 'payables', 'count' => (int) $overdue->n,
                    ]);
                } elseif ($soon) {
                    $add([
                        'key' => 'payables_soon', 'group' => 'dinero', 'level' => 'info', 'icon' => 'bi-credit-card',
                        'title' => $soon === 1 ? '1 cuenta por pagar vence pronto' : "$soon cuentas por pagar vencen pronto",
                        'detail' => 'En los próximos 3 días.',
                        'url' => route('payables.index'), 'target' => 'payables', 'count' => $soon,
                    ]);
                }
            }

            if ($setting->isMultiCurrency() && $can('exchange_rates.edit')) {
                $missing = array_values(array_filter($setting->extraCurrencies(), fn ($c) => !ExchangeRate::forDay($company->id, $c)));
                if ($missing) {
                    $add([
                        'key' => 'exchange_rate', 'group' => 'dinero', 'level' => 'warning', 'icon' => 'bi-currency-exchange',
                        'title' => 'Falta el tipo de cambio de hoy',
                        'detail' => implode(', ', $missing) . ': mientras no lo cargues se usa el último.',
                        'url' => route('exchange-rates.index'), 'target' => 'exchange_rates', 'count' => count($missing),
                    ]);
                }
            }
        }

        // ───── Clientes y suscripción ─────
        if ($on('clientes')) {
            if ($can('clients.view', 'crm')) {
                $bdays = Client::withoutGlobalScopes()->where('company_id', $company->id)->whereNull('deleted_at')
                    ->whereNotNull('birthdate')->whereMonth('birthdate', today()->month)->whereDay('birthdate', today()->day)
                    ->orderBy('full_name')->pluck('full_name');
                if ($bdays->isNotEmpty()) {
                    $marketing = $can('marketing.view', 'marketing');
                    $add([
                        'key' => 'birthdays', 'group' => 'clientes', 'level' => 'info', 'icon' => 'bi-cake2',
                        'title' => $bdays->count() === 1 ? 'Hoy cumple años 1 cliente' : "Hoy cumplen años {$bdays->count()} clientes",
                        'detail' => $this->names($bdays) . ($marketing ? ' · Salúdalos por WhatsApp.' : ''),
                        'url' => $marketing ? route('marketing.birthdays') : route('clients.index'),
                        'target' => $marketing ? 'birthdays' : 'clients', 'count' => $bdays->count(),
                    ]);
                }
            }

            if (!$user->is_super_admin && $has('my-company.view')) {
                $sub = $company->currentSubscription();
                $status = $sub?->computedStatus();
                $days = $sub?->daysLeft();
                if ($status === 'grace') {
                    $add([
                        'key' => 'subscription', 'group' => 'clientes', 'level' => 'danger', 'icon' => 'bi-exclamation-octagon',
                        'title' => 'Tu suscripción de Glamora venció',
                        'detail' => 'Estás en el período de gracia: renueva para no perder el acceso.',
                        'url' => route('my-company.edit'), 'target' => 'company',
                    ]);
                } elseif (in_array($status, ['trial', 'active'], true) && $days !== null && $days <= 10) {
                    $when = $days <= 0 ? 'hoy' : ($days === 1 ? 'mañana' : "en $days días");
                    $add([
                        'key' => 'subscription', 'group' => 'clientes', 'level' => 'warning', 'icon' => 'bi-calendar-x',
                        'title' => ($status === 'trial' ? 'La prueba de Glamora termina ' : 'Tu suscripción de Glamora vence ') . $when,
                        'detail' => 'Renueva a tiempo para no perder el acceso.',
                        'url' => route('my-company.edit'), 'target' => 'company',
                    ]);
                }
            }
        }

        // Lo urgente primero.
        $order = ['danger' => 0, 'warning' => 1, 'info' => 2];
        usort($alerts, fn ($a, $b) => $order[$a['level']] <=> $order[$b['level']]);

        return $alerts;
    }

    /** «Ana, Bea, Carla y 2 más» */
    protected function names($names, int $max = 3): string
    {
        $names = collect($names)->values();
        $shown = $names->take($max)->implode(', ');

        return $names->count() > $max ? $shown . ' y ' . ($names->count() - $max) . ' más' : $shown;
    }
}
