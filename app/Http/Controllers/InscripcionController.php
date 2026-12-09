<?php

namespace App\Http\Controllers;

use App\Models\InscripcionMesa;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class InscripcionController extends Controller
{
    public function index(Request $request): View
    {
        $alumno = Auth::user()->persona;

        $inscripciones = $alumno->inscripcionesMesa()
            ->with('mesaExamen.materia.nombreMateria', 'mesaExamen.estadoMesa', 'mesaExamen.turnoExamen', 'mesaExamen.llamadoExamen', 'estadoInscripcion')
            ->orderByDesc('fecha_inscripcion')
            ->get();

        $seleccionadaId = $request->query(
            'ver',
            $inscripciones->first(fn ($i) => $i->estadoInscripcion->nombre_estado === 'En proceso')?->id_inscripcion
                ?? $inscripciones->first()?->id_inscripcion
        );
        $seleccionada = $inscripciones->firstWhere('id_inscripcion', (int) $seleccionadaId);

        return view('inscripciones.index', [
            'inscripciones' => $inscripciones,
            'seleccionada' => $seleccionada,
        ]);
    }

    public function cancelar(InscripcionMesa $inscripcion): RedirectResponse
    {
        $alumno = Auth::user()->persona;

        abort_unless($inscripcion->id_persona_alumno === $alumno->id_persona, 403);

        $inscripcion->load('mesaExamen.estadoMesa', 'mesaExamen.materia', 'estadoInscripcion');
        $mesa = $inscripcion->mesaExamen;

        // Antes solo se podía mientras estaba "En proceso": apenas secretaría
        // la aceptaba, el botón de baja desaparecía. Ahora vale hasta el
        // último día del período de inscripción (inclusive), aceptada o no.
        if ($inscripcion->estadoInscripcion->nombre_estado === 'Rechazado') {
            return back()->withErrors(['baja' => 'Esta inscripción fue rechazada: no hace falta darse de baja.']);
        }

        if (! $mesa->permiteBajaDelAlumno()) {
            return back()->withErrors(['baja' => 'El período de inscripción terminó el ' . \App\Support\FechaEsp::corta($mesa->fecha_fin_inscripcion) . '. Para darte de baja comunicate con secretaría.']);
        }

        $inscripcion->delete();

        return redirect()->route('inscripciones.index')->with('status', 'Te diste de baja de la mesa de ' . $mesa->materia->nombre . '.');
    }
}
