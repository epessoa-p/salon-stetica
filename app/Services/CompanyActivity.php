<?php

namespace App\Services;

use App\Models\Company;
use App\Models\CompanySetting;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Actividad, suscripción y uso de las empresas, para Plataforma › Empresas.
 *
 * Actividad = lo más reciente entre el último uso de un usuario
 * (company_user.last_seen_at) y el último registro creado (venta, cita,
 * cliente…). Semáforo: activa (≤ 3 días), poco uso (≤ 14), sin actividad.
 */
class CompanyActivity
{
    public const ACTIVE_DAYS = 3;
    public const LOW_DAYS = 14;

    /** Nivel => [etiqueta, color]. */
    public const LEVELS = [
        'active'   => ['Activa', '#16a34a'],
        'low'      => ['Poco uso', '#f59e0b'],
        'inactive' => ['Sin actividad', '#dc2626'],
        'never'    => ['Sin uso', '#9ca3af'],
    ];

    /** Estado de suscripción => [etiqueta, clase del badge]. */
    public const SUB_STATUS = [
        'trial'    => ['En prueba', 'bg-info-subtle text-info-emphasis'],
        'active'   => ['Activa', 'bg-success-subtle text-success-emphasis'],
        'grace'    => ['En gracia', 'bg-warning-subtle text-warning-emphasis'],
        'expired'  => ['Vencida', 'bg-danger-subtle text-danger-emphasis'],
        'canceled' => ['Cancelada', 'bg-secondary-subtle text-secondary-emphasis'],
        'none'     => ['Sin plan', 'bg-secondary-subtle text-secondary-emphasis'],
    ];

    /** Tablas que cuentan como «último registro»: tabla => qué es. */
    public const RECORDS = [
        'sales'        => 'Venta',
        'appointments' => 'Cita',
        'clients'      => 'Cliente',
        'expenses'     => 'Gasto',
        'entries'      => 'Compra',
        'products'     => 'Producto',
        'services'     => 'Servicio',
    ];

    /**
     * Resumen de varias empresas (con pocas consultas, agrupadas): por id de
     * empresa, su actividad, suscripción, usuarios y región.
     */
    public function summaries(Collection $companies): array
    {
        $ids = $companies->pluck('id')->all();
        if (!$ids) {
            return [];
        }

        // Último uso y usuarios activos por empresa.
        $pivots = DB::table('company_user as cu')->join('users as u', 'u.id', '=', 'cu.user_id')
            ->whereIn('cu.company_id', $ids)->whereNull('u.deleted_at')
            ->get(['cu.company_id', 'cu.active', 'cu.last_seen_at', 'cu.last_seen_via', 'u.name', 'u.active as user_active'])
            ->groupBy('company_id');

        // Último registro: el más reciente de cada tabla, por empresa.
        $records = [];
        foreach (self::RECORDS as $table => $label) {
            if (!Schema::hasColumn($table, 'company_id')) {
                continue;
            }
            DB::table($table)->whereIn('company_id', $ids)
                ->when(Schema::hasColumn($table, 'deleted_at'), fn ($q) => $q->whereNull('deleted_at'))
                ->groupBy('company_id')->selectRaw('company_id, MAX(created_at) as at')->get()
                ->each(function ($r) use (&$records, $label) {
                    if ($r->at && (!isset($records[$r->company_id]) || $r->at > $records[$r->company_id]['at'])) {
                        $records[$r->company_id] = ['at' => $r->at, 'type' => $label];
                    }
                });
        }

        $settings = CompanySetting::whereIn('company_id', $ids)->get()->keyBy('company_id');
        $out = [];
        foreach ($companies as $company) {
            $rows = $pivots->get($company->id, collect());
            $seen = $rows->filter(fn ($r) => $r->last_seen_at)->sortByDesc('last_seen_at')->first();
            $record = $records[$company->id] ?? null;
            $sub = $company->relationLoaded('subscriptions') ? $company->subscriptions->sortByDesc('id')->first() : $company->currentSubscription();
            $status = $sub ? $sub->computedStatus() : 'none';
            $setting = $settings->get($company->id);

            $seenAt = $seen ? Carbon::parse($seen->last_seen_at) : null;
            $recordAt = $record ? Carbon::parse($record['at']) : null;
            $last = collect([$seenAt, $recordAt])->filter()->max();

            $out[$company->id] = [
                'last_seen_at'   => $seenAt,
                'last_seen_by'   => $seen?->name,
                'last_seen_via'  => $seen?->last_seen_via,
                'last_record_at' => $recordAt,
                'last_record'    => $record['type'] ?? null,
                'last_activity'  => $last,
                'days'           => $last ? (int) $last->copy()->startOfDay()->diffInDays(today(), false) : null,
                'level'          => $this->level($last),
                'users'          => $rows->filter(fn ($r) => $r->active && $r->user_active)->count(),
                'users_limit'    => $sub?->effectiveLimitFor('users'),
                'subscription'   => $sub,
                'status'         => $status,
                'days_left'      => $sub && in_array($status, ['trial', 'active', 'grace'], true) ? $sub->daysLeft() : null,
                'country'        => $setting?->country,
                'currency'       => $setting?->currency ? strtoupper($setting->currency) : null,
            ];
        }

        return $out;
    }

    public function level(?Carbon $last): string
    {
        if (!$last) {
            return 'never';
        }
        $days = $last->copy()->startOfDay()->diffInDays(today(), false);

        return $days <= self::ACTIVE_DAYS ? 'active' : ($days <= self::LOW_DAYS ? 'low' : 'inactive');
    }

    /** Detalle para la ficha: el resumen más el uso del mes, cupos, pagos y la app. */
    public function detail(Company $company): array
    {
        $base = $this->summaries(collect([$company]))[$company->id];
        $setting = CompanySetting::firstOrNew(['company_id' => $company->id]);
        $monthStart = today()->startOfMonth();
        $sub = $base['subscription'];

        $sales = DB::table('sales')->where('company_id', $company->id)->whereNull('deleted_at')
            ->where('status', 'completada')->where('sale_date', '>=', $monthStart)
            ->selectRaw('COUNT(*) as n, COALESCE(SUM(total - COALESCE(returned_total, 0)), 0) as amount')->first();
        $appointments = DB::table('appointments')->where('company_id', $company->id)
            ->when(Schema::hasColumn('appointments', 'deleted_at'), fn ($q) => $q->whereNull('deleted_at'))
            ->where('starts_at', '>=', $monthStart)->where('starts_at', '<', today()->addDay())
            ->selectRaw("COUNT(*) as n, SUM(status IN ('en_atencion','completada')) as done")->first();
        $limit = fn (string $r) => $sub?->effectiveLimitFor($r);

        // Último inicio de sesión de cualquier usuario del salón.
        $login = DB::table('company_user as cu')->join('users as u', 'u.id', '=', 'cu.user_id')
            ->where('cu.company_id', $company->id)->whereNull('u.deleted_at')->whereNotNull('u.last_login_at')
            ->orderByDesc('u.last_login_at')->first(['u.name', 'u.last_login_at', 'u.last_login_via']);
        // Uso de la app: último uso de un token de algún usuario del salón.
        $appUsed = DB::table('personal_access_tokens as t')
            ->join('company_user as cu', fn ($j) => $j->on('cu.user_id', '=', 't.tokenable_id')->where('cu.company_id', $company->id))
            ->where('t.tokenable_type', \App\Models\User::class)->max('t.last_used_at');
        $payment = DB::table('subscription_payments')->where('company_id', $company->id)->where('status', 'confirmed')
            ->orderByDesc('confirmed_at')->first(['amount', 'currency', 'confirmed_at', 'period_end']);

        return $base + [
            'last_login_at'  => $login ? Carbon::parse($login->last_login_at) : null,
            'last_login_by'  => $login?->name,
            'last_login_via' => $login?->last_login_via,
            'app_used_at'    => $appUsed ? Carbon::parse($appUsed) : null,
            'month' => [
                'sales'        => (int) $sales->n,
                'amount'       => $setting->exists ? $setting->money((float) $sales->amount) : number_format((float) $sales->amount, 2),
                'appointments' => (int) $appointments->n,
                'attended'     => (int) $appointments->done,
                'new_clients'  => DB::table('clients')->where('company_id', $company->id)->whereNull('deleted_at')->where('created_at', '>=', $monthStart)->count(),
            ],
            'quota' => [
                'users'    => [$base['users'], $limit('users')],
                'branches' => [$company->resourceCount('branches'), $limit('branches')],
                'personal' => [$company->resourceCount('personal'), $limit('personal')],
                'cajas'    => [$company->resourceCount('cajas'), $limit('cajas')],
            ],
            'last_payment' => $payment ? [
                'at'     => $payment->confirmed_at ? Carbon::parse($payment->confirmed_at) : null,
                'amount' => trim(($payment->currency ? strtoupper($payment->currency) . ' ' : '') . number_format((float) $payment->amount, 2)),
            ] : null,
        ];
    }

    /** Último acceso de cada usuario del salón: user_id => [visto, por dónde, inicio de sesión, app]. */
    public function users(Company $company): array
    {
        $apps = DB::table('personal_access_tokens')->where('tokenable_type', \App\Models\User::class)
            ->groupBy('tokenable_id')->selectRaw('tokenable_id, MAX(last_used_at) as at')->pluck('at', 'tokenable_id');

        return DB::table('company_user as cu')->join('users as u', 'u.id', '=', 'cu.user_id')->where('cu.company_id', $company->id)
            ->get(['u.id', 'cu.last_seen_at', 'cu.last_seen_via', 'u.last_login_at', 'u.last_login_via'])
            ->mapWithKeys(fn ($r) => [$r->id => [
                'seen_at'  => $r->last_seen_at ? Carbon::parse($r->last_seen_at) : null,
                'seen_via' => $r->last_seen_via,
                'login_at' => $r->last_login_at ? Carbon::parse($r->last_login_at) : null,
                'login_via'=> $r->last_login_via,
                'app_at'   => !empty($apps[$r->id]) ? Carbon::parse($apps[$r->id]) : null,
            ]])->all();
    }

    /** «hace 5 min», «hace 3 h», «ayer», «hace 4 días», o la fecha. */
    public static function ago(?Carbon $at): string
    {
        if (!$at) {
            return 'Nunca';
        }
        $minutes = (int) max(0, $at->diffInMinutes(now(), false));
        $days = (int) $at->copy()->startOfDay()->diffInDays(today(), false);

        return match (true) {
            $minutes < 1     => 'ahora',
            $minutes < 60    => "hace $minutes min",
            $days <= 0       => 'hace ' . intdiv($minutes, 60) . ' h',
            $days === 1      => 'ayer',
            $days <= 60      => "hace $days días",
            default          => $at->format('d/m/Y'),
        };
    }
}
