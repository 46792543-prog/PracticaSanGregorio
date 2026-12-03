<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AnioLectivo;
use App\Models\AsignacionProfesorMateria as Designacion;
use App\Models\Materia;
use App\Models\Profesor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Designar a un profesor en una materia, desde su ficha (Profesores → ficha
 * del docente):
 *  - Materia no práctica: un solo docente.
 *  - Materia práctica: puede tener varios docentes.
 *  - Tipo (Titular / Interino / Suplente / Provisional), alta, baja prevista y resolución.
 * La institución paga por materia dictada (ver Materia::precio_mensual,
 * configurado en Liquidación por materia) — la designación en sí no lleva horas ni horario.
 */
class DesignacionController extends Controller
{
    public function store(Request $request, Profesor $profesor): RedirectResponse
    {
        $data = $request->validate([
            'id_materia' => ['required', Rule::exists('materia', 'id_materia')->where('activa', true)],
            'id_anio_lectivo' => ['required', 'exists:anio_lectivo,id_anio_lectivo'],
            'tipo' => ['required', Rule::in(Designacion::TIPOS)],
            'fecha_alta' => ['required', 'date'],
            'fecha_baja' => ['nullable', 'date', 'after:fecha_alta'],
            // El año lectivo se agrega solo (1022e/s → "1022e/s/2026").
            'resolucion_numero' => ['nullable', 'string', 'max:25'],
        ]);

        $this->crear([
            'id_profesor' => $profesor->id_profesor,
            'id_materia' => $data['id_materia'],
            'id_anio_lectivo' => $data['id_anio_lectivo'],
            'tipo' => $data['tipo'],
            'activa' => true,
            'fecha_alta' => $data['fecha_alta'],
            'fecha_baja' => $data['fecha_baja'] ?? null,
            'resolucion_numero' => $data['resolucion_numero'] ?? null,
        ], new Designacion());

        return back()->with('status', "Se agregó la materia a {$profesor->apellido}, {$profesor->nombre}.");
    }

    // Termina la designación (queda en el historial como Finalizada).
    public function finalizar(Profesor $profesor, Designacion $designacion): RedirectResponse
    {
        abort_unless($designacion->id_profesor === $profesor->id_profesor, 404);

        $designacion->update(['activa' => false, 'fecha_baja' => $designacion->fecha_baja && $designacion->fecha_baja->lt(today()) ? $designacion->fecha_baja : today()]);

        return back()->with('status', 'Se finalizó la materia.');
    }

    public function destroy(Profesor $profesor, Designacion $designacion): RedirectResponse
    {
        abort_unless($designacion->id_profesor === $profesor->id_profesor, 404);

        $designacion->delete();

        return back()->with('status', 'Se quitó la materia.');
    }

    /**
     * Crea o actualiza una designación aplicando las reglas de negocio (un
     * solo docente por materia, salvo prácticas). $data ya viene validado en
     * forma y tipos por quien llama — lo usa también ProfesorController al
     * cargar la asignación de un profesor en el Paso 4 de su alta.
     */
    public function crear(array $data, Designacion $designacion): Designacion
    {
        $materia = Materia::with('nombreMateria', 'carrera')->find($data['id_materia']);

        // Las otras designaciones vigentes de esa materia en el año (sin contar esta).
        $otras = Designacion::vigentes()->with('profesor.persona')
            ->where('id_materia', $materia->id_materia)
            ->where('id_anio_lectivo', $data['id_anio_lectivo'])
            ->when($designacion->exists, fn ($q) => $q->whereKeyNot($designacion->id_asignacion))
            ->get();

        // Una designación inactiva no cuenta: no choca con las demás.
        if (! $data['activa']) {
            $otras = collect();
        }

        // El mismo docente no puede estar dos veces en la misma materia.
        if ($otras->contains('id_profesor', (int) $data['id_profesor'])) {
            throw ValidationException::withMessages(['id_profesor' => 'Ese profesor ya tiene una designación en esta materia este año.']);
        }

        // No práctica: un solo docente. Práctica: pueden ser varios.
        if (! $materia->es_taller && ($otro = $otras->first())) {
            throw ValidationException::withMessages(['id_materia' => "«{$materia->nombre}» ya está designada a {$otro->profesor->apellido}, {$otro->profesor->nombre}. Marcá la materia como práctica para que puedan ser varios docentes."]);
        }

        $designacion->fill([
            'id_profesor' => $data['id_profesor'],
            'id_materia' => $materia->id_materia,
            'id_anio_lectivo' => $data['id_anio_lectivo'],
            'tipo' => $data['tipo'],
            'fecha_alta' => $data['fecha_alta'],
            'fecha_baja' => $data['fecha_baja'] ?? null,
            'resolucion' => ! empty($data['resolucion_numero']) ? $data['resolucion_numero'] . '/' . AnioLectivo::find($data['id_anio_lectivo'])->anio : null,
            'fecha_asignacion' => $designacion->fecha_asignacion ?? now(),
            'activa' => (bool) $data['activa'],
        ])->save();

        return $designacion;
    }
}
