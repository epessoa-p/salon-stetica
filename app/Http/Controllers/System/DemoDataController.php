<?php

namespace App\Http\Controllers\System;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\DemoBatch;
use App\Services\DemoData\BatchEraser;
use App\Services\DemoData\Generator;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;

/**
 * Plataforma › Datos de prueba (solo super admin): genera ventas, citas,
 * compras, gastos y clientes en empresas marcadas como demo, y borra lotes.
 */
class DemoDataController extends Controller
{
    public function index(Request $request)
    {
        $demos = Company::where('is_demo', true)->orderBy('name')->get();
        $company = $demos->firstWhere('id', $request->integer('company')) ?? $demos->first();

        return view('system.demo_data.index', [
            'demos'     => $demos,
            'company'   => $company,
            'readiness' => $company ? Generator::readiness($company) : null,
            'batches'   => $company ? DemoBatch::with('creator')->where('company_id', $company->id)->latest('id')->get() : collect(),
            'others'    => Company::where('is_demo', false)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function generate(Request $request, Generator $generator)
    {
        $kinds = Generator::KINDS;
        $data = $request->validate([
            'company_id' => ['required', 'integer'],
            'date_from'  => ['required', 'date'],
            'date_to'    => ['required', 'date', 'after_or_equal:date_from', 'before_or_equal:' . today()->addDays(90)->toDateString()],
            'kinds'      => ['required', 'array', 'min:1'],
            'kinds.*'    => ['string', 'in:' . implode(',', array_keys($kinds))],
            'qty'        => ['nullable', 'array'],
        ], [
            'kinds.required'          => 'Elige al menos qué generar.',
            'date_to.after_or_equal'  => 'La fecha «hasta» debe ser igual o posterior a «desde».',
            'date_to.before_or_equal' => 'Las citas futuras pueden ir hasta 90 días adelante.',
        ]);

        $company = Company::where('is_demo', true)->find($data['company_id']);
        if (!$company) {
            return back()->withInput()->withErrors(['company_id' => 'Solo se generan datos en empresas marcadas como demo.']);
        }
        $from = Carbon::parse($data['date_from']);
        $to = Carbon::parse($data['date_to']);
        if ($from->diffInDays($to) > Generator::MAX_DAYS) {
            return back()->withInput()->withErrors(['date_from' => 'El rango puede ser de hasta un año.']);
        }

        // Cantidad de cada tipo marcado, dentro de su máximo.
        $counts = [];
        foreach ($data['kinds'] as $kind) {
            $max = $kinds[$kind][3];
            $counts[$kind] = $max === 1 ? 1 : max(0, min($max, (int) ($data['qty'][$kind] ?? $kinds[$kind][2])));
        }

        try {
            $batch = $generator->generate($company, $from, $to, $counts, auth()->user());
        } catch (DomainException $e) {
            return back()->withInput()->withErrors(['error' => $e->getMessage()]);
        } catch (\Throwable $e) {
            Log::error('Datos de prueba: falló la generación', ['company' => $company->id, 'error' => $e->getMessage()]);

            return back()->withInput()->withErrors(['error' => 'No se pudieron generar los datos: ' . $e->getMessage()]);
        }

        return redirect()->route('demo-data.index', ['company' => $company->id])
            ->with('success', 'Lote #' . $batch->id . ' generado: ' . self::describe($batch->summary['created'] ?? []) . '.')
            ->with('demo_batch', $batch->id);
    }

    /** Marca o desmarca una empresa como demo. Marcarla pide escribir su nombre. */
    public function mark(Request $request)
    {
        $data = $request->validate([
            'company_id' => ['required', 'exists:companies,id'],
            'is_demo'    => ['required', 'boolean'],
            'confirm'    => ['nullable', 'string'],
        ]);
        $company = Company::findOrFail($data['company_id']);

        if ($data['is_demo']) {
            if (mb_strtolower(trim($data['confirm'] ?? '')) !== mb_strtolower(trim($company->name))) {
                return back()->withErrors(['confirm' => 'Escribe el nombre exacto de la empresa para confirmar que es de demostración.']);
            }
            $company->forceFill(['is_demo' => true])->save();

            return redirect()->route('demo-data.index', ['company' => $company->id])->with('success', "«{$company->name}» quedó marcada como empresa demo.");
        }

        $company->forceFill(['is_demo' => false])->save();

        return redirect()->route('demo-data.index')->with('success', "«{$company->name}» ya no es empresa demo. Sus lotes siguen guardados: vuelve a marcarla si quieres borrarlos.");
    }

    public function destroy(DemoBatch $batch, BatchEraser $eraser)
    {
        if (!$batch->company?->is_demo) {
            return back()->withErrors(['error' => 'La empresa ya no está marcada como demo: márcala de nuevo para borrar sus lotes.']);
        }

        try {
            $rows = $eraser->erase($batch);
        } catch (DomainException $e) {
            return back()->withErrors(['error' => $e->getMessage()]);
        }

        return redirect()->route('demo-data.index', ['company' => $batch->company_id])
            ->with('success', "Lote #{$batch->id} borrado: se quitaron {$rows} registros y se restauraron stock y costos.");
    }

    /** «40 ventas, 27 citas (13 cobradas)…» */
    public static function describe(array $created): string
    {
        $labels = [
            'catalog' => 'ítems de catálogo', 'clients' => 'clientes', 'appointments' => 'citas', 'sales' => 'ventas',
            'purchases' => 'compras', 'expenses' => 'gastos', 'cash_sessions' => 'turnos de caja',
        ];
        $parts = [];
        foreach ($labels as $key => $label) {
            if (!empty($created[$key])) {
                $parts[] = $created[$key] . ' ' . $label . ($key === 'appointments' && !empty($created['appointment_sales']) ? ' (' . $created['appointment_sales'] . ' cobradas)' : '');
            }
        }

        return $parts ? implode(', ', $parts) : 'nada';
    }
}
