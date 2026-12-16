<?php

namespace App\Http\Controllers\System;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Subscription;
use App\Models\SubscriptionPayment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class SubscriptionPaymentController extends Controller
{
    public function __construct()
    {
        $this->middleware('check-role:super_admin');
    }

    /**
     * Registra un pago manual (queda pendiente de confirmación).
     */
    public function store(Request $request, Company $company)
    {
        $subscription = $company->currentSubscription();
        if (!$subscription) {
            return back()->withErrors(['error' => 'La empresa no tiene una suscripción/plan asignado.']);
        }

        $validated = $request->validate([
            'amount' => 'required|numeric|min:0',
            'method' => 'required|in:transferencia,qr,efectivo',
            'reference' => 'nullable|string|max:255',
            'paid_at' => 'nullable|date',
            'proof' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:2048',
            'notes' => 'nullable|string|max:2000',
            'confirm_now' => 'nullable|boolean',
        ]);

        $payment = new SubscriptionPayment([
            'subscription_id' => $subscription->id,
            'company_id' => $company->id,
            'amount' => $validated['amount'],
            'currency' => $subscription->plan->currency ?? config('saas.currency'),
            'method' => $validated['method'],
            'reference' => $validated['reference'] ?? null,
            'paid_at' => $validated['paid_at'] ?? now(),
            'status' => 'pending',
            'notes' => $validated['notes'] ?? null,
            'created_by' => auth()->id(),
        ]);

        if ($request->hasFile('proof')) {
            $payment->proof = $request->file('proof')->store('payments', 'public');
        }

        $payment->save();

        if ($request->boolean('confirm_now')) {
            $this->applyConfirmation($payment);
            return redirect()->route('subscriptions.show', $company)->with('success', 'Pago registrado y confirmado. Suscripción renovada.');
        }

        return redirect()->route('subscriptions.show', $company)->with('success', 'Pago registrado (pendiente de confirmación).');
    }

    /**
     * Confirma un pago pendiente y renueva la suscripción.
     */
    public function confirm(SubscriptionPayment $payment)
    {
        if ($payment->status === 'confirmed') {
            return back()->withErrors(['error' => 'Este pago ya fue confirmado.']);
        }

        $this->applyConfirmation($payment);

        return back()->with('success', 'Pago confirmado. Suscripción renovada.');
    }

    public function reject(SubscriptionPayment $payment)
    {
        if ($payment->status === 'confirmed') {
            return back()->withErrors(['error' => 'No puedes rechazar un pago ya confirmado.']);
        }

        $payment->update(['status' => 'rejected']);

        return back()->with('success', 'Pago rechazado.');
    }

    /**
     * Elimina un pago del historial. Si estaba confirmado, la suscripción pierde
     * los días que ese pago le había sumado, y los pagos confirmados después se
     * corren esos mismos días (su periodo venía a continuación de este).
     */
    /**
     * Qué pasaría al eliminar un pago, para avisarlo antes y para impedir lo grave:
     * un pago confirmado no se elimina si la suscripción quedaría vencida o en
     * gracia (el salón quedaría bloqueado o solo de consulta).
     *
     * @return array{allowed: bool, level: string, title: string, text: string, days: int, new_end: ?\Illuminate\Support\Carbon}
     */
    public static function deletionImpact(SubscriptionPayment $payment): array
    {
        $proof = $payment->proof ? ' También se borra el comprobante adjunto.' : '';
        if ($payment->status !== 'confirmed') {
            return [
                'allowed' => true, 'level' => 'info', 'days' => 0, 'new_end' => null,
                'title'   => 'Se borra del historial',
                'text'    => ($payment->status === 'pending' ? 'Es un pago pendiente: nunca sumó días.' : 'Es un pago rechazado: nunca sumó días.')
                    . ' La suscripción no cambia.' . $proof,
            ];
        }

        $subscription = $payment->subscription;
        if (!$payment->period_start || !$payment->period_end || !$subscription?->ends_at) {
            return [
                'allowed' => true, 'level' => 'warning', 'days' => 0, 'new_end' => null,
                'title'   => 'Pago confirmado sin periodo registrado',
                'text'    => 'Se borra del historial, pero la fecha de vencimiento no cambia: revísala a mano en «Editar» si este pago la había extendido.' . $proof,
            ];
        }

        $days = (int) $payment->period_start->diffInDays($payment->period_end);
        $newEnd = $subscription->ends_at->copy()->subDays($days);
        $after = (clone $subscription)->forceFill(['ends_at' => $newEnd]);
        $status = $after->computedStatus();
        $until = 'vencería el ' . $newEnd->format('d/m/Y');

        if (in_array($status, ['expired', 'grace'], true)) {
            return [
                'allowed' => false, 'level' => 'danger', 'days' => $days, 'new_end' => $newEnd,
                'title'   => 'No se puede eliminar',
                'text'    => "Este pago sumó {$days} días. Sin él la suscripción {$until} y el salón quedaría "
                    . ($status === 'expired' ? 'bloqueado' : 'en periodo de gracia (solo consulta, sin poder vender)')
                    . '. Si se registró por error, primero registra y confirma el pago correcto; después podrás eliminar este.',
            ];
        }

        return [
            'allowed' => true, 'level' => 'warning', 'days' => $days, 'new_end' => $newEnd,
            'title'   => "La suscripción pierde {$days} días",
            'text'    => "Este pago confirmado sumó {$days} días. Al eliminarlo la suscripción {$until} (hoy vence el "
                . $subscription->ends_at->format('d/m/Y') . ') y los pagos posteriores corren sus fechas.' . $proof,
        ];
    }

    public function destroy(SubscriptionPayment $payment)
    {
        // Lo grave no se hace: se valida aquí también, no solo en la pantalla.
        $impact = self::deletionImpact($payment);
        if (!$impact['allowed']) {
            return back()->withErrors(['error' => $impact['title'] . ': ' . $impact['text']]);
        }

        $days = 0;
        $endsAt = null;

        DB::transaction(function () use ($payment, &$days, &$endsAt) {
            $payment = SubscriptionPayment::whereKey($payment->id)->lockForUpdate()->firstOrFail();

            if ($payment->status === 'confirmed' && $payment->period_start && $payment->period_end) {
                $days = (int) $payment->period_start->diffInDays($payment->period_end);
                $subscription = Subscription::whereKey($payment->subscription_id)->lockForUpdate()->first();

                if ($subscription && $days > 0) {
                    if ($subscription->ends_at) {
                        $subscription->update(['ends_at' => $subscription->ends_at->copy()->subDays($days)]);
                        $endsAt = $subscription->fresh()->ends_at;
                    }

                    SubscriptionPayment::where('subscription_id', $payment->subscription_id)
                        ->where('id', '!=', $payment->id)
                        ->where('status', 'confirmed')
                        ->whereDate('period_start', '>=', $payment->period_end->toDateString())
                        ->get()
                        ->each(fn ($later) => $later->update([
                            'period_start' => $later->period_start->copy()->subDays($days),
                            'period_end'   => $later->period_end?->copy()->subDays($days),
                        ]));
                }
            }

            if ($payment->proof) {
                Storage::disk('public')->delete($payment->proof);
            }
            $payment->delete();
        });

        $message = 'Pago eliminado del historial.';
        if ($days > 0) {
            $message .= " La suscripción se acortó {$days} día(s)" . ($endsAt ? ': ahora vence el ' . $endsAt->format('d/m/Y') . '.' : '.');
        }

        return back()->with('success', $message);
    }

    /**
     * Cambia el periodo que cubre un pago confirmado (p. ej. un pago hecho durante la
     * prueba quedó empezando al fin de la prueba y sumó días de más).
     *
     * El vencimiento de la suscripción se mueve lo mismo que el fin del periodo, y los
     * pagos confirmados que venían a continuación se corren esos mismos días.
     */
    public function updatePeriod(Request $request, SubscriptionPayment $payment)
    {
        if ($payment->status !== 'confirmed' || !$payment->period_start || !$payment->period_end) {
            return back()->withErrors(['error' => 'Solo se puede cambiar el periodo de un pago confirmado.']);
        }

        $validated = $request->validate([
            'period_start' => 'required|date',
            'period_end'   => 'required|date|after:period_start',
            'reason'       => 'nullable|string|max:500',
        ], [
            'period_end.after' => 'El fin del periodo debe ser posterior al inicio.',
        ]);

        $endsAt = null;
        DB::transaction(function () use ($payment, $validated, &$endsAt) {
            $payment = SubscriptionPayment::whereKey($payment->id)->lockForUpdate()->firstOrFail();
            $subscription = Subscription::whereKey($payment->subscription_id)->lockForUpdate()->firstOrFail();

            $oldStart = $payment->period_start->copy();
            $oldEnd = $payment->period_end->copy();
            $newStart = \Illuminate\Support\Carbon::parse($validated['period_start'])->startOfDay();
            $newEnd = \Illuminate\Support\Carbon::parse($validated['period_end'])->startOfDay();
            $delta = (int) $oldEnd->diffInDays($newEnd, false);

            if ($delta !== 0) {
                // Los pagos posteriores venían a continuación de este: se corren igual.
                SubscriptionPayment::where('subscription_id', $payment->subscription_id)
                    ->where('id', '!=', $payment->id)
                    ->where('status', 'confirmed')
                    ->whereNotNull('period_start')
                    ->whereDate('period_start', '>=', $oldEnd->toDateString())
                    ->get()
                    ->each(fn ($later) => $later->update([
                        'period_start' => $later->period_start->copy()->addDays($delta),
                        'period_end'   => $later->period_end?->copy()->addDays($delta),
                    ]));

                $subscription->update([
                    'ends_at' => $subscription->ends_at
                        ? $subscription->ends_at->copy()->addDays($delta)
                        : $newEnd->copy()->endOfDay(),
                ]);
            }

            // Queda constancia en las notas del pago.
            $line = sprintf('Periodo cambiado de %s → %s a %s → %s por %s el %s.',
                $oldStart->format('d/m/Y'), $oldEnd->format('d/m/Y'), $newStart->format('d/m/Y'), $newEnd->format('d/m/Y'),
                auth()->user()?->name ?? 'sistema', now()->format('d/m/Y H:i'))
                . (!empty($validated['reason']) ? ' Motivo: ' . $validated['reason'] : '');

            $payment->update([
                'period_start' => $newStart->toDateString(),
                'period_end'   => $newEnd->toDateString(),
                'notes'        => trim(($payment->notes ? $payment->notes . "\n" : '') . $line),
            ]);

            $endsAt = $subscription->fresh()->effectiveEndsAt();
        });

        $status = $payment->subscription()->first()?->computedStatus();
        $message = 'Periodo actualizado.' . ($endsAt ? ' La suscripción vence el ' . $endsAt->format('d/m/Y') . '.' : '');
        if (in_array($status, ['expired', 'grace'], true)) {
            $message .= $status === 'expired' ? ' Atención: quedó vencida y el salón está bloqueado.' : ' Atención: quedó en periodo de gracia (solo consulta).';
        }

        return back()->with('success', $message);
    }

    /**
     * Aplica la confirmación: marca el pago y extiende la suscripción.
     */
    protected function applyConfirmation(SubscriptionPayment $payment): void
    {
        DB::transaction(function () use ($payment) {
            $subscription = $payment->subscription()->with('plan')->first();
            $billingDays = (int) ($subscription->plan->billing_days ?? 30);

            // El nuevo periodo arranca en el vencimiento vigente (si aún es futuro) o desde hoy.
            $currentEnd = $subscription->effectiveEndsAt();
            $periodStart = ($currentEnd && $currentEnd->isFuture()) ? $currentEnd->copy() : now();
            $newEnd = $periodStart->copy()->addDays($billingDays);

            $subscription->update([
                'status' => 'active',
                'starts_at' => $subscription->starts_at ?? now(),
                'ends_at' => $newEnd,
            ]);

            $payment->update([
                'status' => 'confirmed',
                'confirmed_by' => auth()->id(),
                'confirmed_at' => now(),
                'period_start' => $periodStart->toDateString(),
                'period_end' => $newEnd->toDateString(),
            ]);
        });
    }
}
