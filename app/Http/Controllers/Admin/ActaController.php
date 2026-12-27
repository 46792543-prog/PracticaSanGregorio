<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Acta;
use App\Models\Carrera;
use App\Models\CondicionAlumno;
use App\Models\DetalleActa;
use App\Models\EstadoInscripcion;
use App\Models\HistorialAlumno;
use App\Models\InscripcionMesa;
use App\Models\MesaExamen;
use App\Models\Persona;
use App\Models\TipoActa;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;
use Illuminate\View\View;

class ActaController extends Controller
{
    public function index(Request $request): View
    {
        $mesas = MesaExamen::with('materia.carrera', 'tribunal.profesor.persona', 'tribunal.rolTribunal')
            ->whereHas('estadoMesa', fn ($q) => $q->whereIn('nombre_estado', ['Finalizada', 'Programada']))
            ->when($request->query('carrera'), fn ($q, $c) => $q->whereHas('materia', fn ($w) => $w->where('id_carrera', $c)))
            ->orderByDesc('fecha_examen')
            ->get();

        $mesaSeleccionada = null;

        if ($request->query('mesa')) {
            $mesaSeleccionada = MesaExamen::with('materia.carrera', 'tribunal.profesor.persona', 'tribunal.rolTribunal')->find($request->query('mesa'));
        }
        $mesaSeleccionada ??= $mesas->first();

        $datos = $mesaSeleccionada
            ? $this->cargarDatosMesa($mesaSeleccionada, $request)
            : ['inscripcionesAceptadas' => collect(), 'acta' => null, 'condicion' => $this->condicion($request), 'orden' => $this->orden($request), 'cantidadPorCondicion' => collect()];

        return view('admin.actas.index', [
            'mesas' => $mesas,
            'carreras' => Carrera::orderBy('nombre_carrera')->get(),
            'mesaSeleccionada' => $mesaSeleccionada,
            'filtroCarrera' => $request->query('carrera'),
        ] + $datos);
    }

    public function show(Request $request, MesaExamen $mesa): View
    {
        return view('admin.actas.show', $this->cargarDatosMesa($mesa, $request));// muestra el detalle del acta, con los campos para cargar notas y resultados
    }

    public function pdf(Request $request, MesaExamen $mesa): Response
    {
        $datos = $this->cargarDatosMesa($mesa, $request);
        $pdf = Pdf::loadView('admin.actas.pdf', $datos)->setPaper('a4');// genera el pdf del acta, con los campos cargados

        return $pdf->stream("acta-{$datos['condicion']}-{$mesa->id_mesa}.pdf");
    }

    /** Acta que se está mirando: la de alumnos regulares (por defecto) o la de libres. */
    private function condicion(Request $request): string
    {
        return $request->input('condicion') === InscripcionMesa::LIBRE ? InscripcionMesa::LIBRE : InscripcionMesa::REGULAR;
    }

    /** Alfabético por apellido (por defecto, lo exige el ministerio) u orden de inscripción. */
    private function orden(Request $request): string
    {
        return $request->input('orden') === 'inscripcion' ? 'inscripcion' : 'alfabetico';
    }

    private function cargarDatosMesa(MesaExamen $mesa, Request $request): array
    {
        $mesa->load('materia.carrera', 'turnoExamen', 'llamadoExamen', 'anioLectivo', 'tribunal.profesor.persona', 'tribunal.rolTribunal');

        $condicion = $this->condicion($request);
        $orden = $this->orden($request);

        $activas = $mesa->inscripciones()
            ->whereHas('estadoInscripcion', fn ($q) => $q->whereIn('nombre_estado', ['Aceptado', 'En proceso']))
            ->with('personaAlumno')
            ->orderBy('fecha_inscripcion')
            ->orderBy('id_inscripcion')
            ->get();

        $inscripcionesAceptadas = $activas->where('condicion', $condicion)->values();

        if ($orden === 'alfabetico') {
            $inscripcionesAceptadas = InscripcionMesa::ordenAlfabetico($inscripcionesAceptadas);
        }

        $acta = Acta::with('detalles')->where('id_mesa', $mesa->id_mesa)->where('condicion', $condicion)->first();

        return [
            'mesa' => $mesa,
            'inscripcionesAceptadas' => $inscripcionesAceptadas,
            'acta' => $acta,
            'condicion' => $condicion,
            'orden' => $orden,
            'cantidadPorCondicion' => $activas->countBy('condicion'),
            'tribunalPorRol' => $mesa->tribunal->keyBy(fn ($t) => $t->rolTribunal->nombre_rol ?? ''),
        ];
    }

    /**
     * Única forma de guardar un acta: la cierra de una — ya no existe un
     * paso intermedio de "borrador" (generaba confusión con dos botones).
     * Para imprimirla está el botón aparte "Imprimir acta", que no depende
     * de esto.
     */
    public function cerrar(Request $request, MesaExamen $mesa): RedirectResponse
    {
        $condicion = $this->guardarActa($request, $mesa);

        $mesa->update(['id_estado_mesa' => \App\Models\EstadoMesa::where('nombre_estado', 'Finalizada')->value('id_estado_mesa')]);

        return redirect()->route('admin.actas.index', ['mesa' => $mesa->id_mesa, 'condicion' => $condicion, 'orden' => $this->orden($request)])
            ->with('status', 'Acta de alumnos ' . ($condicion === InscripcionMesa::LIBRE ? 'libres' : 'regulares') . ' cerrada correctamente.');
    }

    /**
     * Carga manual por DNI: para alumnos que rindieron pero no se anotaron
     * solos desde su cuenta (se los acepta directo). Entra al acta que se
     * está mirando: la de regulares o la de libres.
     */
    public function agregarAlumno(Request $request, MesaExamen $mesa): RedirectResponse
    {
        $data = $request->validate([
            'dni' => ['required', 'digits:8'],
        ]);

        $condicion = $this->condicion($request);
        $mesa->load('materia');

        $persona = Persona::whereHas('usuario.rol', fn ($q) => $q->where('nombre_rol', 'Alumno'))
            ->where('dni', $data['dni'])
            ->first();

        if (! $persona) {
            return back()->withErrors(['dni' => 'No se encontró ningún alumno con ese DNI.']);
        }

        $cursaEsaCarrera = $persona->inscripcionesCarrera()->where('id_carrera', $mesa->materia->id_carrera)->exists();

        if (! $cursaEsaCarrera) {
            return back()->withErrors(['dni' => "{$persona->apellido}, {$persona->nombre} (DNI {$persona->dni}) no está inscripto en la carrera de esta materia."]);
        }

        $idEstadoAceptado = EstadoInscripcion::where('nombre_estado', 'Aceptado')->value('id_estado_inscripcion');

        $inscripcion = InscripcionMesa::firstOrNew(['id_mesa' => $mesa->id_mesa, 'id_persona_alumno' => $persona->id_persona]);
        $inscripcion->fecha_inscripcion ??= now();
        $inscripcion->id_estado_inscripcion = $idEstadoAceptado;
        $inscripcion->condicion = $condicion;
        $inscripcion->save();

        return back()->with('status', "Se agregó a {$persona->apellido}, {$persona->nombre} (DNI {$persona->dni}) al acta de alumnos " . ($condicion === InscripcionMesa::LIBRE ? 'libres' : 'regulares') . '.');
    }

    /**
     * La institución saca a un alumno del acta (por ejemplo, pidió la baja
     * después de cerrado el período de inscripción). Se borra su inscripción
     * a la mesa y la fila que tuviera cargada en el acta. Si ya tiene un
     * resultado en un acta cerrada no se lo quita: ese resultado ya pasó a
     * su historial académico.
     */
    public function quitarAlumno(Request $request, MesaExamen $mesa, InscripcionMesa $inscripcion): RedirectResponse
    {
        abort_unless($inscripcion->id_mesa === $mesa->id_mesa, 404);

        $inscripcion->load('personaAlumno');
        $acta = Acta::where('id_mesa', $mesa->id_mesa)->where('condicion', $inscripcion->condicion)->first();
        $detalle = $acta?->detalles()->where('id_persona_alumno', $inscripcion->id_persona_alumno)->first();

        if ($acta?->estado === 'generada' && in_array($detalle?->resultado, ['aprobado', 'desaprobado'], true)) {
            return back()->withErrors(['acta' => "No se puede quitar a {$inscripcion->personaAlumno->apellido}: ya tiene el examen {$detalle->resultado} en el acta cerrada y figura en su historial."]);
        }

        $detalle?->delete();
        $inscripcion->delete();

        return redirect()->route('admin.actas.index', ['mesa' => $mesa->id_mesa, 'condicion' => $inscripcion->condicion, 'orden' => $this->orden($request)])
            ->with('status', "Se quitó a {$inscripcion->personaAlumno->apellido}, {$inscripcion->personaAlumno->nombre} del acta.");
    }

    private function guardarActa(Request $request, MesaExamen $mesa): string
    {
        $condicion = $this->condicion($request);

        $data = $request->validate([
            'libro' => ['nullable', 'string', 'max:20'],
            'folio' => ['nullable', 'string', 'max:20'],
            'observaciones' => ['nullable', 'string'],
            'notas' => ['array'],
            'notas.*.nota_escrito' => ['nullable', function ($attribute, $value, $fail) {
                // "A" = ausente a la parte escrita (rindió la oral igual). Además del número 0-10 de siempre.
                if ($value === null || $value === '' || strtoupper($value) === 'A') {
                    return;
                }

                if (! is_numeric($value) || $value < 0 || $value > 10) {
                    $fail('El escrito tiene que ser un número de 0 a 10, o "A" si estuvo ausente.');
                }
            }],
            'notas.*.nota_oral' => ['nullable', 'numeric', 'min:0', 'max:10'],
            'notas.*.nota_final' => ['nullable', 'numeric', 'min:0', 'max:10'],
            'notas.*.resultado' => ['nullable', 'in:aprobado,desaprobado,ausente'],
        ]);

        $acta = Acta::updateOrCreate(
            ['id_mesa' => $mesa->id_mesa, 'condicion' => $condicion],
            [
                'libro' => $data['libro'] ?? null,
                'folio' => $data['folio'] ?? null,
                'id_tipo_acta' => TipoActa::where('nombre_tipo', 'Acta de Examen Final')->value('id_tipo_acta'),
                'observaciones' => $data['observaciones'] ?? null,
                'id_secretario_creador' => Auth::user()->id_persona,
                'estado' => 'generada',
                'fecha_generacion' => now(),
            ]
        );

        // Solo se guardan notas de alumnos inscriptos en esta condición: así
        // un libre nunca termina en el acta de regulares ni al revés.
        $alumnosDeEstaActa = $mesa->inscripciones()->where('condicion', $condicion)->pluck('id_persona_alumno')->all();

        foreach ($data['notas'] ?? [] as $idPersonaAlumno => $nota) {
            if (! in_array((int) $idPersonaAlumno, $alumnosDeEstaActa)) {
                continue;
            }

            $notaEscrito = $nota['nota_escrito'] ?? null;
            if ($notaEscrito !== null && strtoupper($notaEscrito) === 'A') {
                $notaEscrito = 'A';
            }

            DetalleActa::updateOrCreate(
                ['id_acta' => $acta->id_acta, 'id_persona_alumno' => $idPersonaAlumno],
                [
                    'nota_escrito' => $notaEscrito,
                    'nota_oral' => $nota['nota_oral'] ?? null,
                    'nota_final' => $nota['nota_final'] ?? 0,
                    'resultado' => $nota['resultado'] ?? '',
                ]
            );

            $this->sincronizarHistorial($mesa, (int) $idPersonaAlumno, $nota['resultado'] ?? null, $nota['nota_final'] ?? null, $condicion);
        }

        return $condicion;
    }

    /**
     * El resultado del acta pasa a ser la condición oficial de la materia en
     * el historial del alumno (lo que ve en su perfil) — antes quedaba solo
     * en el acta y nunca se reflejaba ahí. "Ausente" no cambia nada: no
     * rindió, sigue en condiciones de anotarse a otra mesa. Un libre que
     * desaprueba sigue Libre (pasarlo a "Final Desaprobado" lo volvería regular).
     */
    private function sincronizarHistorial(MesaExamen $mesa, int $idPersonaAlumno, ?string $resultado, mixed $notaFinal, string $condicion): void
    {
        if (! in_array($resultado, ['aprobado', 'desaprobado'], true)) {
            return;
        }

        if ($condicion === InscripcionMesa::LIBRE && $resultado === 'desaprobado') {
            return;
        }

        $historial = HistorialAlumno::where('id_persona_alumno', $idPersonaAlumno)
            ->where('id_materia', $mesa->id_materia)
            ->latest('id_anio_lectivo')
            ->first();

        if (! $historial) {
            return;
        }

        $idCondicion = CondicionAlumno::where('nombre_condicion', $resultado === 'aprobado' ? 'Examen Final' : 'Final Desaprobado')
            ->value('id_condicion');

        $historial->update([
            'id_condicion' => $idCondicion,
            'nota_cursada' => $notaFinal !== null && $notaFinal !== '' ? max(1, min(10, (int) round((float) $notaFinal))) : $historial->nota_cursada,
            'fecha_ultima_modificacion' => $mesa->fecha_examen,
        ]);
    }
}
