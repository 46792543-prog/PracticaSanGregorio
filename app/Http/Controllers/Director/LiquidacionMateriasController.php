<?php

namespace App\Http\Controllers\Director;

use App\Http\Controllers\Controller;
use App\Models\Materia;
use App\Models\PagoDocente;
use App\Support\LiquidacionDocente;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Liquidación por materia (panel de Dirección): cuánto le corresponde cobrar
 * a cada docente en un mes, según las materias que tiene designadas — el
 * precio de cada materia se configura en esta misma pantalla.
 */
class LiquidacionMateriasController extends Controller
{
    public function index(Request $request): View
    {
        $periodo = $this->periodo($request->query('periodo'));
        $liquidacion = LiquidacionDocente::delMes($periodo);

        // Pagos ya registrados ese mes, para marcar Pagado / Pendiente.
        $pagos = PagoDocente::with('estadoPago')->whereDate('periodo', $periodo->copy()->startOfMonth())->get()->keyBy('id_profesor');

        $materiasPorCarrera = Materia::with(['carrera', 'nombreMateria'])
            ->where('activa', true)
            ->orderBy('numero_orden')
            ->get()
            ->groupBy(fn (Materia $m) => $m->carrera->nombre ?? 'Sin carrera');

        return view('director.liquidacion-materias.index', [
            'periodo' => $periodo,
            'liquidacion' => $liquidacion,
            'pagos' => $pagos,
            'materiasPorCarrera' => $materiasPorCarrera,
        ]);
    }

    // Carga rápida: precio mensual de todas las materias, en un solo guardado.
    public function actualizarPrecios(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'precios' => ['required', 'array'],
            'precios.*' => ['nullable', 'numeric', 'min:0', 'max:10000000'],
        ]);

        foreach ($data['precios'] as $idMateria => $precio) {
            Materia::whereKey($idMateria)->update(['precio_mensual' => $precio]);
        }

        return redirect()->route('director.liquidacion-materias.index', $request->only('periodo'))
            ->with('status', 'Precios de materias actualizados.');
    }

    // Para Pago de docentes: cuánto le corresponde a un docente en un mes (JSON).
    public function calcular(Request $request): JsonResponse
    {
        $request->validate(['profesor' => ['required', 'exists:profesor,id_profesor'], 'periodo' => ['required', 'date_format:Y-m']]);

        return response()->json(LiquidacionDocente::calcular($request->integer('profesor'), $this->periodo($request->query('periodo'))));
    }

    private function periodo(?string $valor): Carbon
    {
        return $valor && preg_match('/^\d{4}-\d{2}$/', $valor) ? Carbon::parse($valor . '-01') : now()->startOfMonth();
    }
}
