<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class EstadoAcademicoController extends Controller
{
    public function index(Request $request): View
    {
        $alumno = Auth::user()->persona;
        $inscripcionCarrera = $alumno->carreraElegida()?->load('carrera', 'anioCursada');

        $busqueda = trim((string) $request->query('q'));
        $condicionFiltro = $request->query('condicion');

        $materias = $inscripcionCarrera
            ? $inscripcionCarrera->materiasDelPlan()
                ->with(['requisitos', 'nombreMateria', 'anioCursada', 'periodo', 'regimen', 'historial' => fn ($q) => $q->where('id_persona_alumno', $alumno->id_persona)->with('condicion', 'anioLectivo')])
                ->when($busqueda, fn ($q) => $q->whereHas('nombreMateria', fn ($n) => $n->where('nombre', 'like', "%{$busqueda}%")))
                ->orderBy('id_anio_cursada')
                ->get()
                ->sortBy('nombre')
            : collect();

        $materias = $materias->map(function ($materia) use ($alumno) {
            // La última cursada (año lectivo más reciente): si la recursa, se ve la recursada, no la vieja.
            $historial = $materia->historial->sortBy(fn ($h) => [$h->anioLectivo?->anio ?? 0, $h->id_historial])->last();
            $condicion = strtolower($historial?->condicion?->nombre_condicion ?? 'pendiente');
            $estadoVisual = $condicion;

            if ($condicion === 'regular' && $historial?->regularidad_vencida) {
                $estadoVisual = 'vencida';
            } elseif ($condicion === 'pendiente' && $materia->correlativasFaltantes($alumno)->isNotEmpty()) {
                $estadoVisual = 'no_disponible';
            }

            $materia->condicion_alumno = $condicion;
            $materia->estado_visual = $estadoVisual;
            $materia->nota_alumno = $historial->nota_cursada ?? null;
            $materia->libro_folio = $historial?->libro_folio;
            $materia->fecha_limite = $historial?->fecha_limite_calculada;
            $materia->anio_cursada_num = $materia->anioCursada->id_anio_cursada ?? null;

            return $materia;
        });

        $regularidades = [
            'vigentes' => $materias->where('estado_visual', 'regular')->count(),
            'vencidas' => $materias->where('estado_visual', 'vencida')->count(),
            'recursando' => $materias->where('estado_visual', 'recursando')->count(),
        ];

        if ($condicionFiltro) {
            $materias = $materias->where('estado_visual', $condicionFiltro);
        }

        $materiasPorAnio = $materias->groupBy('anio_cursada_num')->sortKeys();
        $nombresAnio = [1 => '1er Año', 2 => '2do Año', 3 => '3er Año'];

        return view('estado-academico.index', [
            'inscripcionCarrera' => $inscripcionCarrera,
            'materiasPorAnio' => $materiasPorAnio,
            'nombresAnio' => $nombresAnio,
            'busqueda' => $busqueda,
            'condicionFiltro' => $condicionFiltro,
            'regularidades' => $regularidades,
        ]);
    }
}
