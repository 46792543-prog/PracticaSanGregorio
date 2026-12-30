<?php

namespace App\Http\Controllers\Admin;

use App\Rules\EmailValido;
use App\Http\Controllers\Controller;
use App\Mail\ClaveInicialMail;
use App\Mail\CodigoRecuperacionMail;
use App\Models\AnioCursada;
use App\Models\AnioLectivo;
use App\Models\Carrera;
use App\Models\ConfiguracionCuota;
use App\Models\CondicionAlumno;
use App\Models\ControlDocumentacion;
use App\Models\CuotaAlumno;
use App\Models\DetalleActa;
use App\Models\Equivalencia;
use App\Models\EstadoInscripcion;
use App\Models\EstadoUsuario;
use App\Models\FichaRespuesta;
use App\Models\FichaSeccion;
use App\Models\HistorialAlumno;
use App\Models\InscripcionCarrera;
use App\Models\InscripcionMesa;
use App\Models\Materia;
use App\Models\MatriculaAlumno;
use App\Models\Persona;
use App\Models\Rol;
use App\Models\TurnoCursada;
use App\Models\Usuario;
use App\Support\Auditor;
use App\Support\CambioDePlan;
use App\Support\CorteActivo;
use App\Support\GeneradorCuotas;
use App\Support\PersonaPorDni;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class AlumnoController extends Controller
{
    private const SESSION_KEY = 'alta_alumno';

    public function index(Request $request): View
    {
        $carreraId = $request->query('carrera');
        $estado = $request->query('estado');
        $busqueda = trim((string) $request->query('q'));
        // Modalidad de cursada (Regular, Recursante, Libre, Cursada completa):
        // sirve para identificar de un vistazo a los recursantes.
        $modalidad = in_array($request->query('modalidad'), CondicionAlumno::MODALIDADES_CURSADA, true) ? $request->query('modalidad') : null;

        $query = Persona::whereHas('usuario.rol', fn ($q) => $q->where('nombre_rol', 'Alumno'))
            ->with([
                'inscripcionesCarrera' => fn ($q) => $q->with('carrera', 'estadoInscripcion', 'anioCursada', 'condicion')->latest('id_inscripcion_carrera'),
                'cuotas',
            ]);

        if ($busqueda) {
            $query->where(fn ($q) => $q->where('nombre', 'like', "%{$busqueda}%")
                ->orWhere('apellido', 'like', "%{$busqueda}%")
                ->orWhere('dni', 'like', "%{$busqueda}%"));
        }

        if ($carreraId) {
            $query->whereHas('inscripcionesCarrera', fn ($q) => $q->where('id_carrera', $carreraId));
        }

        $corteActivo = CorteActivo::actual();

        if ($corteActivo) {
            $query->whereHas('inscripcionesCarrera', fn ($q) => $q->where('id_anio_lectivo', $corteActivo->id_anio_lectivo));
        }

        if ($modalidad) {
            $query->whereHas('inscripcionesCarrera', fn ($q) => $q
                ->when($carreraId, fn ($qq) => $qq->where('id_carrera', $carreraId))
                ->when($corteActivo, fn ($qq) => $qq->where('id_anio_lectivo', $corteActivo->id_anio_lectivo))
                ->whereHas('condicion', fn ($qq) => $qq->where('nombre_condicion', $modalidad)));
        }

        if ($estado === 'baja') {
            $query->whereHas('inscripcionesCarrera.estadoInscripcion', fn ($q) => $q->where('nombre_estado', 'Baja'));
        } elseif ($estado === 'activo') {
            $query->whereHas('inscripcionesCarrera')
                ->whereDoesntHave('inscripcionesCarrera.estadoInscripcion', fn ($q) => $q->where('nombre_estado', 'Baja'));
        }

        $alumnos = $query->orderBy('apellido')->paginate(8)->withQueryString();

        $carreras = Carrera::orderBy('nombre_carrera')->get();

        $inscripcionesCarrera = InscripcionCarrera::when($carreraId, fn ($q) => $q->where('id_carrera', $carreraId))
            ->when($corteActivo, fn ($q) => $q->where('id_anio_lectivo', $corteActivo->id_anio_lectivo));
        $totalEnCarrera = (clone $inscripcionesCarrera)->count();
        $activos = (clone $inscripcionesCarrera)->whereHas('estadoInscripcion', fn ($q) => $q->where('nombre_estado', 'Activo'))->count();
        $recursantes = (clone $inscripcionesCarrera)
            ->whereHas('estadoInscripcion', fn ($q) => $q->where('nombre_estado', 'Activo'))
            ->whereHas('condicion', fn ($q) => $q->where('nombre_condicion', CondicionAlumno::RECURSANTE))
            ->count();
        $docPendiente = Persona::whereHas('usuario.rol', fn ($q) => $q->where('nombre_rol', 'Alumno'))
            ->whereHas('documentacion.estadoDocumento', fn ($q) => $q->whereIn('nombre_estado', ['Pendiente', 'Rechazado']))
            ->count();
        $conDeuda = Persona::whereHas('usuario.rol', fn ($q) => $q->where('nombre_rol', 'Alumno'))
            ->whereHas('cuotas', fn ($q) => $q->where('pagado', false)
                ->when($corteActivo, fn ($qq) => $qq->where('id_anio_lectivo', $corteActivo->id_anio_lectivo)))
            ->count();

        return view('admin.alumnos.index', [
            'alumnos' => $alumnos,
            'carreras' => $carreras,
            'carreraId' => $carreraId,
            'estado' => $estado,
            'modalidad' => $modalidad,
            'modalidades' => CondicionAlumno::MODALIDADES_CURSADA,
            'recursantes' => $recursantes,
            'busqueda' => $busqueda,
            'totalEnCarrera' => $totalEnCarrera,
            'activos' => $activos,
            'docPendiente' => $docPendiente,
            'conDeuda' => $conDeuda,
            'corteActivo' => $corteActivo,
        ]);
    }

    public function show(Request $request, Persona $persona): View
    {
        $persona->load([
            'usuario',
            'inscripcionesCarrera.carrera',
            'inscripcionesCarrera.anioLectivo',
            'inscripcionesCarrera.anioCursada',
            'inscripcionesCarrera.turnoCursada',
            'inscripcionesCarrera.condicion',
            'inscripcionesCarrera.estadoInscripcion',
            'historialAlumno.materia.nombreMateria',
            'historialAlumno.materia.anioCursada',
            'historialAlumno.materia.regimen',
            'historialAlumno.condicion',
            'cuotas.mes',
            'cuotas.anioLectivo',
            'documentacion.documentoRequisito',
        ]);

        // Carrera que se está viendo. La elegida va primera en la lista (la vista
        // usa la primera inscripción) y el historial y las cuotas se filtran por ella.
        $carreraPedida = $request->integer('carrera') ?: null;
        $inscripcion = $this->inscripcionDe($persona, $carreraPedida) ?? $this->inscripcionDe($persona, $carreraPedida, null);
        $idCarrera = $inscripcion?->id_carrera;
        $carrerasAlumno = $persona->inscripcionesCarrera->pluck('carrera')->filter()->unique('id_carrera')->values();
        $persona->setRelation('inscripcionesCarrera', $persona->inscripcionesCarrera->sortByDesc(fn ($i) => $i->id_carrera === $idCarrera)->values());
        $persona->setRelation('historialAlumno', $persona->historialAlumno->filter(fn ($h) => $h->materia?->id_carrera === $idCarrera)->values());
        $persona->setRelation('cuotas', $persona->cuotas->where('id_carrera', $idCarrera)->values());

        $fichaSecciones = FichaSeccion::where('activo', true)
            ->with(['campos' => fn ($q) => $q->where('activo', true)])
            ->orderBy('orden')
            ->get();
        $fichaRespuestas = $persona->fichaRespuestas()->get()->keyBy('id_campo');

        $progresoPromocion = $this->progresoPromocion($persona, $idCarrera);

        // Historial académico: datos para mostrarlo como un analítico —
        // solo consulta, la carga/corrección se hace desde "Cargar historial
        // previo" o mientras el alumno cursa/rinde.
        $inscripcionOriginal = $persona->inscripcionesCarrera->sortBy('id_inscripcion_carrera')->first();
        $anioIngreso = $persona->anioIngresoCarrera();

        $actasPorMateria = DetalleActa::where('id_persona_alumno', $persona->id_persona)
            ->whereHas('acta', fn ($q) => $q->where('estado', 'generada'))
            ->with('acta.mesaExamen')
            ->get()
            ->keyBy(fn (DetalleActa $d) => $d->acta->mesaExamen->id_materia);

        $inscripcionActiva = $persona->inscripcionesCarrera->first();
        $totalMateriasPlan = $inscripcionActiva
            ? $inscripcionActiva->materiasDelPlan()->where('activa', true)->count()
            : 0;
        $materiasAprobadasTotal = $persona->historialAlumno
            ->filter(fn (HistorialAlumno $h) => CondicionAlumno::esAprobada($h->condicion?->nombre_condicion))
            ->pluck('id_materia')
            ->unique()
            ->count();
        $porcentajeAvance = $totalMateriasPlan > 0 ? (int) round($materiasAprobadasTotal / $totalMateriasPlan * 100) : 0;

        $montoActualCuota = ConfiguracionCuota::de(CorteActivo::id(), $idCarrera, $persona->inscripcionCarreraActiva($idCarrera)?->id_turno_cursada)?->montoVigente();

        return view('admin.alumnos.show', [
            'alumno' => $persona,
            'fichaSecciones' => $fichaSecciones,
            'fichaRespuestas' => $fichaRespuestas,
            'progresoPromocion' => $progresoPromocion,
            'anioIngreso' => $anioIngreso,
            'actasPorMateria' => $actasPorMateria,
            'totalMateriasPlan' => $totalMateriasPlan,
            'materiasAprobadasTotal' => $materiasAprobadasTotal,
            'porcentajeAvance' => $porcentajeAvance,
            'montoActualCuota' => $montoActualCuota,
            'carrerasAlumno' => $carrerasAlumno,
            'idCarrera' => $idCarrera,
            // Para "Inscribir en otra carrera": solo las carreras activas en las que todavía no está.
            'carrerasDisponibles' => Carrera::with('turnos')->whereHas('estadoCarrera', fn ($q) => $q->where('nombre_estado', 'Activa'))
                ->whereNotIn('id_carrera', $carrerasAlumno->pluck('id_carrera'))->orderBy('nombre_carrera')->get(),
            'aniosLectivos' => AnioLectivo::orderByDesc('anio')->get(),
            'aniosCursada' => AnioCursada::orderBy('id_anio_cursada')->get(),
            'turnos' => TurnoCursada::orderBy('id_turno_cursada')->get(),
            'corteActivoId' => CorteActivo::id(),
        ] + $this->datosCambioDePlan($request, $inscripcion));
    }

    // PDF del historial académico (análitico) del alumno en la carrera que se está viendo.
    public function historialPdf(Request $request, Persona $persona): Response
    {
        $persona->load(['historialAlumno.materia.anioCursada', 'historialAlumno.condicion']);

        $carreraPedida = $request->integer('carrera') ?: null;
        $inscripcion = $this->inscripcionDe($persona, $carreraPedida) ?? $this->inscripcionDe($persona, $carreraPedida, null);
        $idCarrera = $inscripcion?->id_carrera;

        $historial = $persona->historialAlumno
            ->filter(fn (HistorialAlumno $h) => $h->materia?->id_carrera === $idCarrera)
            ->sortBy([['materia.anioCursada.id_anio_cursada', 'asc'], ['materia.nombre', 'asc']]);

        $actasPorMateria = DetalleActa::where('id_persona_alumno', $persona->id_persona)
            ->whereHas('acta', fn ($q) => $q->where('estado', 'generada'))
            ->with('acta.mesaExamen')
            ->get()
            ->keyBy(fn (DetalleActa $d) => $d->acta->mesaExamen->id_materia);

        $totalMateriasPlan = $inscripcion ? $inscripcion->materiasDelPlan()->where('activa', true)->count() : 0;
        $materiasAprobadasTotal = $historial
            ->filter(fn (HistorialAlumno $h) => CondicionAlumno::esAprobada($h->condicion?->nombre_condicion))
            ->pluck('id_materia')
            ->unique()
            ->count();
        $porcentajeAvance = $totalMateriasPlan > 0 ? (int) round($materiasAprobadasTotal / $totalMateriasPlan * 100) : 0;

        $pdf = Pdf::loadView('admin.alumnos.historial-pdf', [
            'alumno' => $persona,
            'inscripcion' => $inscripcion,
            'historial' => $historial,
            'anioIngreso' => $persona->anioIngresoCarrera(),
            'actasPorMateria' => $actasPorMateria,
            'totalMateriasPlan' => $totalMateriasPlan,
            'materiasAprobadasTotal' => $materiasAprobadasTotal,
            'porcentajeAvance' => $porcentajeAvance,
        ])->setPaper('a4');

        return $pdf->stream("historial-academico-{$persona->dni}.pdf");
    }

    // Para el panel "Pasar a otro plan": planes destino, el elegido y la vista previa.
    private function datosCambioDePlan(Request $request, ?InscripcionCarrera $inscripcion): array
    {
        $destinos = $inscripcion
            ? $inscripcion->carrera->planes()->get()->filter(fn ($p) => $p->estado() === 'Vigente' && $p->id_plan_estudio !== $inscripcion->id_plan_estudio)->values()
            : collect();
        $destino = $destinos->firstWhere('id_plan_estudio', $request->integer('plan_destino')) ?? $destinos->first();

        return [
            'planActual' => $inscripcion?->plan,
            'planesDestino' => $destinos,
            'planDestino' => $destino,
            'vistaPreviaPlan' => $destino ? CambioDePlan::vistaPrevia($inscripcion, $destino) : null,
            'impedimentoPlan' => $destino ? CambioDePlan::impedimento($inscripcion, $destino) : null,
        ];
    }

    public function cambiarPlan(Request $request, Persona $persona): RedirectResponse
    {
        $data = $request->validate([
            'id_carrera' => ['required', 'exists:carrera,id_carrera'],
            'id_plan_destino' => ['required', 'exists:plan_estudio,id_plan_estudio'],
        ]);

        $inscripcion = $this->inscripcionDe($persona, (int) $data['id_carrera']);
        $destino = \App\Models\PlanEstudio::findOrFail($data['id_plan_destino']);
        abort_unless($inscripcion, 404);

        if ($motivo = CambioDePlan::impedimento($inscripcion, $destino)) {
            return back()->withErrors(['plan' => $motivo]);
        }

        $copiadas = CambioDePlan::aplicar($inscripcion, $destino);

        return back()->with('status', "Se pasó a {$persona->nombre} {$persona->apellido} al {$destino->nombre}. Se le reconocieron {$copiadas} registro(s) de su historial.");
    }

    // Inscribe a un alumno que ya existe en otra carrera. Desde ahí, cada
    // carrera tiene sus cuotas, su matrícula y su bloqueo por deuda.
    public function inscribirCarrera(Request $request, Persona $persona): RedirectResponse
    {
        $data = $request->validate([
            'carrera_id' => ['required', 'exists:carrera,id_carrera',
                Rule::unique('inscripcion_carrera', 'id_carrera')->where('id_persona_alumno', $persona->id_persona)],
            'anio_cursada_id' => ['required', 'exists:anio_cursada,id_anio_cursada'],
            'anio_lectivo_id' => ['required', 'exists:anio_lectivo,id_anio_lectivo'],
            'turno_cursada_id' => ['required', 'exists:turno_cursada,id_turno_cursada'],
        ], ['carrera_id.unique' => 'El alumno ya está inscripto en esa carrera.']);

        $plan = $this->planParaInscribir($data['carrera_id'], $data['anio_lectivo_id']);
        $this->validarTurnoDeCarrera($data['carrera_id'], $data['turno_cursada_id']);

        InscripcionCarrera::create([
            'id_persona_alumno' => $persona->id_persona,
            'id_carrera' => $data['carrera_id'],
            'id_plan_estudio' => $plan->id_plan_estudio,
            'id_anio_cursada' => $data['anio_cursada_id'],
            'id_anio_lectivo' => $data['anio_lectivo_id'],
            'id_turno_cursada' => $data['turno_cursada_id'],
            'id_condicion' => CondicionAlumno::where('nombre_condicion', 'Regular')->value('id_condicion'),
            'id_estado_inscripcion' => EstadoInscripcion::where('nombre_estado', 'Activo')->value('id_estado_inscripcion'),
            'id_secretario_registra' => Auth::user()->id_persona,
        ]);
        GeneradorCuotas::paraAlumno($persona->id_persona); // sus cuotas del año, si ya hay configuración cargada

        return redirect()->route('admin.alumnos.show', [$persona, 'carrera' => $data['carrera_id']])
            ->with('status', 'Se inscribió al alumno en ' . Carrera::find($data['carrera_id'])->nombre_carrera
                . '. Generale la matrícula y las cuotas de esta carrera desde Registrar Cuotas.');
    }

    // El turno elegido tiene que ser uno de los que ofrece la carrera.
    private function validarTurnoDeCarrera(int|string $idCarrera, int|string $idTurno): void
    {
        if (! Carrera::find($idCarrera)?->ofreceTurno($idTurno)) {
            throw \Illuminate\Validation\ValidationException::withMessages(['turno_cursada_id' => 'La carrera no se dicta en ese turno. Elegí uno de sus turnos (se configuran en Carreras → Editar).']);
        }
    }

    // Plan al que entra un alumno nuevo en esa carrera y año lectivo. Si ninguno
    // acepta inscripciones (cerrado o caducado), no se lo puede inscribir.
    private function planParaInscribir(int|string $idCarrera, int|string $idAnioLectivo): \App\Models\PlanEstudio
    {
        $anio = (int) AnioLectivo::find($idAnioLectivo)?->anio;
        $plan = Carrera::find($idCarrera)?->planParaInscribir($anio);

        if (! $plan) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'carrera_id' => "La carrera no tiene un plan de estudios que acepte inscripciones en {$anio}. Revisá la vigencia en Carreras → Planes.",
            ]);
        }

        return $plan;
    }

    // Inscripción del alumno en una carrera (o la más reciente si no se indica),
    // filtrando por estado ('Activo', 'Baja' o null = cualquiera).
    private function inscripcionDe(Persona $persona, ?int $idCarrera, ?string $estado = 'Activo'): ?InscripcionCarrera
    {
        return $persona->inscripcionesCarrera()
            ->when($idCarrera, fn ($q) => $q->where('id_carrera', $idCarrera))
            ->when($estado, fn ($q) => $q->whereHas('estadoInscripcion', fn ($e) => $e->where('nombre_estado', $estado)))
            ->latest('id_inscripcion_carrera')
            ->first();
    }

    public function create(): View
    {
        return view('admin.alumnos.create', ['datos' => session(self::SESSION_KEY . '.personales', [])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $datos = $request->validate([
            'dni' => ['required', 'digits:8'],
            'apellido' => ['required', 'string', 'max:50', 'regex:/^[\pL\s\'-]+$/u'],
            'nombre' => ['required', 'string', 'max:50', 'regex:/^[\pL\s\'-]+$/u'],
            // EmailValido: formato real (no "1@gmail"), errores de tipeo y que el dominio reciba correo.
            'email' => ['required', new EmailValido, 'max:100', Rule::unique('usuario', 'email')],
        ]);

        // Mismo DNI = misma persona: un docente que además estudia se registra
        // como alumno sobre su persona ya cargada. Lo que no puede es tener dos
        // usuarios para entrar (uno ya existente del personal o de alumno).
        $existente = PersonaPorDni::existente($datos['dni'], $datos['apellido']);

        if ($existente?->usuario) {
            $rol = $existente->usuario->rol?->nombre_rol;

            return back()->withInput()->withErrors(['dni' => $rol === 'Alumno'
                ? "{$existente->apellido}, {$existente->nombre} ya está registrado/a como alumno/a. Para sumarle otra carrera usá \"Inscribir en otra carrera\" desde su ficha."
                : "{$existente->apellido}, {$existente->nombre} ya tiene un usuario del personal ({$rol}). Por ahora una persona tiene un solo usuario para entrar al sistema."]);
        }

        session([self::SESSION_KEY . '.personales' => $datos]);

        return redirect()->route('admin.alumnos.academico');
    }

    public function academicoForm(): View|RedirectResponse
    {
        if (! session(self::SESSION_KEY . '.personales')) {
            return redirect()->route('admin.alumnos.create');
        }

        return view('admin.alumnos.academico', [
            'personales' => session(self::SESSION_KEY . '.personales'),
            'academicos' => session(self::SESSION_KEY . '.academicos', []),
            'carreras' => Carrera::with('turnos')->whereHas('estadoCarrera', fn ($q) => $q->where('nombre_estado', 'Activa'))->orderBy('nombre_carrera')->get(),
            'aniosLectivos' => AnioLectivo::orderByDesc('anio')->get(),
            'corteActivoId' => CorteActivo::id(),
            'aniosCursada' => AnioCursada::orderBy('id_anio_cursada')->get(),
            'turnos' => TurnoCursada::orderBy('id_turno_cursada')->get(),
        ]);
    }

    public function academicoStore(Request $request): RedirectResponse
    {
        abort_unless(session(self::SESSION_KEY . '.personales'), 419);

        $datos = $request->validate([
            'carrera_id' => ['required', 'exists:carrera,id_carrera'],
            'anio_cursada_id' => ['required', 'exists:anio_cursada,id_anio_cursada'],
            'anio_lectivo_id' => ['required', 'exists:anio_lectivo,id_anio_lectivo'],
            'turno_cursada_id' => ['required', 'exists:turno_cursada,id_turno_cursada'],
        ]);

        $this->planParaInscribir($datos['carrera_id'], $datos['anio_lectivo_id']); // que haya un plan abierto ese año
        $this->validarTurnoDeCarrera($datos['carrera_id'], $datos['turno_cursada_id']);
        session([self::SESSION_KEY . '.academicos' => $datos]);

        return redirect()->route('admin.alumnos.acceso');
    }

    public function acceso(): View|RedirectResponse
    {
        if (! session(self::SESSION_KEY . '.personales') || ! session(self::SESSION_KEY . '.academicos')) {
            return redirect()->route('admin.alumnos.create');
        }

        $personales = session(self::SESSION_KEY . '.personales');

        if (! session(self::SESSION_KEY . '.clave')) {
            session([self::SESSION_KEY . '.clave' => $this->generarClave($personales['dni'])]);
        }

        return view('admin.alumnos.acceso', [
            'personales' => $personales,
            'clave' => session(self::SESSION_KEY . '.clave'),
        ]);
    }

    public function confirmar(): RedirectResponse
    {
        $personales = session(self::SESSION_KEY . '.personales');
        $academicos = session(self::SESSION_KEY . '.academicos');
        $clave = session(self::SESSION_KEY . '.clave');

        // Si se perdieron los datos de los pasos anteriores (se tocó
        // "Registrar" dos veces y el primer clic ya lo registró, o se cerró la
        // sesión en otra pestaña) no se muestra el error 419 en blanco: se
        // vuelve al listado con un aviso para revisar si quedó registrado.
        if (! $personales || ! $academicos || ! $clave) {
            return redirect()->route('admin.alumnos.index')->withErrors([
                'registro' => 'No se encontraron los datos del registro (puede que ya se haya registrado con el primer clic, o que la sesión se haya cerrado). Buscá al alumno en el listado y, si no aparece, registralo de nuevo.',
            ]);
        }

        // Si la persona ya estaba cargada (por ejemplo como docente) se usa esa.
        $persona = PersonaPorDni::existente($personales['dni'], $personales['apellido'])
            ?? Persona::create([
                'dni' => $personales['dni'],
                'nombre' => $personales['nombre'],
                'apellido' => $personales['apellido'],
            ]);

        if ($persona->usuario) {
            return redirect()->route('admin.alumnos.create')->withErrors(['dni' => "{$persona->apellido}, {$persona->nombre} ya tiene un usuario en el sistema."]);
        }

        Usuario::create([
            'id_persona' => $persona->id_persona,
            'email' => $personales['email'],
            'password' => Hash::make($clave),
            'debe_cambiar_clave' => true,
            'id_rol' => Rol::where('nombre_rol', 'Alumno')->value('id_rol'),
            'id_estado' => EstadoUsuario::where('nombre_estado', 'Activo')->value('id_estado'),
        ]);

        InscripcionCarrera::create([
            'id_persona_alumno' => $persona->id_persona,
            'id_carrera' => $academicos['carrera_id'],
            'id_plan_estudio' => $this->planParaInscribir($academicos['carrera_id'], $academicos['anio_lectivo_id'])->id_plan_estudio,
            'id_anio_cursada' => $academicos['anio_cursada_id'],
            'id_anio_lectivo' => $academicos['anio_lectivo_id'],
            'id_turno_cursada' => $academicos['turno_cursada_id'],
            'id_condicion' => CondicionAlumno::where('nombre_condicion', 'Regular')->value('id_condicion'),
            'id_estado_inscripcion' => EstadoInscripcion::where('nombre_estado', 'Activo')->value('id_estado_inscripcion'),
            'id_secretario_registra' => Auth::user()->id_persona,
        ]);
        GeneradorCuotas::paraAlumno($persona->id_persona); // sus cuotas del año, si ya hay configuración cargada

        session()->forget(self::SESSION_KEY);

        // Si el correo falla (ej. servidor de mail caído) el alumno igual queda
        // registrado: la secretaría ve la clave en pantalla y se la entrega.
        try {
            Mail::to($personales['email'])->send(new ClaveInicialMail($persona->nombre, $personales['email'], $clave));
            $aviso = "Se envió la clave inicial a {$personales['email']}.";
        } catch (\Throwable $e) {
            report($e);
            $aviso = 'No se pudo enviar el mail: entregale la clave al alumno.';
        }

        return redirect()->route('admin.alumnos.show', $persona)
            ->with('status', "Alumno registrado correctamente. Clave inicial: {$clave}. {$aviso}");
    }
//baja del alumno y reactivacion de la inscripcion a la carrera, con la baja del usuario si lo tuviera
    public function baja(Request $request, Persona $persona): RedirectResponse  
    {
        $inscripcion = $this->inscripcionDe($persona, $request->integer('id_carrera') ?: null);

        abort_unless($inscripcion, 404);

        $inscripcion->update([
            'id_estado_inscripcion' => EstadoInscripcion::where('nombre_estado', 'Baja')->value('id_estado_inscripcion'),
            'fecha_baja' => now(),
            'id_secretario_baja' => Auth::user()->id_persona,
        ]);

        // Las cuotas se frenan: se borran las impagas de los meses siguientes a la
        // baja. Las anteriores y la de este mes quedan (las tiene que pagar).
        $persona->cuotas()->where('id_carrera', $inscripcion->id_carrera)->where('pagado', false)
            ->whereDate('fecha_vencimiento', '>', now()->endOfMonth())->delete();

        // Si el alumno tiene usuario para entrar al sistema, se lo desactiva
        // también: dar de baja la inscripción no debía impedir el login por sí
        // solo, y ahora sí lo hace (ver LoginController::login).
        // Si sigue activo en otra carrera, el usuario no se desactiva.
        if (! $this->inscripcionDe($persona, null)) {
            $persona->usuario?->update([
                'id_estado' => EstadoUsuario::where('nombre_estado', 'Inactivo')->value('id_estado'),
            ]);
        }

        return back()->with('status', "Se dio de baja a {$persona->nombre} {$persona->apellido} en {$inscripcion->carrera->nombre_carrera}.");
    }

    public function alta(Request $request, Persona $persona): RedirectResponse
    {
        $inscripcion = $this->inscripcionDe($persona, $request->integer('id_carrera') ?: null, 'Baja');

        abort_unless($inscripcion, 404);

        $inscripcion->update([
            'id_estado_inscripcion' => EstadoInscripcion::where('nombre_estado', 'Activo')->value('id_estado_inscripcion'),
            'fecha_baja' => null,
            'id_secretario_baja' => null,
        ]);

        // Si el alumno tenía usuario para entrar al sistema, se lo reactiva
        // también (ver AlumnoController::baja y LoginController::login).
        $persona->usuario?->update([
            'id_estado' => EstadoUsuario::where('nombre_estado', 'Activo')->value('id_estado'),
        ]);

        return back()->with('status', "Se dio de alta nuevamente a {$persona->nombre} {$persona->apellido}.");
    }

    /**
     * Secretaría cambia a mano la modalidad de cursada del alumno en una
     * carrera: Regular, Recursante, Libre o Cursada completa. Antes solo se
     * calculaba sola (Recursante si recursaba alguna materia); eso sigue
     * pasando entre Regular y Recursante, pero Libre y Cursada completa
     * quedan como las deja secretaría.
     */
    public function actualizarModalidad(Request $request, Persona $persona): RedirectResponse
    {
        $data = $request->validate([
            'id_carrera' => ['nullable', 'integer'],
            'modalidad' => ['required', 'in:' . implode(',', CondicionAlumno::MODALIDADES_CURSADA)],
        ], [
            'modalidad.in' => 'Elegí una modalidad válida: ' . implode(', ', CondicionAlumno::MODALIDADES_CURSADA) . '.',
        ]);

        $inscripcion = $this->inscripcionDe($persona, $data['id_carrera'] ?? null);

        abort_unless($inscripcion, 404);

        $idCondicion = CondicionAlumno::firstOrCreate(['nombre_condicion' => $data['modalidad']])->id_condicion;

        $inscripcion->update(['id_condicion' => $idCondicion]);

        return back()->with('status', "Modalidad de cursada de {$persona->nombre} {$persona->apellido}: {$data['modalidad']}.");
    }

    // Edición de datos personales y correo del alumno desde secretaría/dirección
    // (ej. cuenta perdida o correo mal ingresado al registrarlo).
    public function actualizarDatos(Request $request, Persona $persona): RedirectResponse
    {
        $datos = $request->validate([
            'nombre' => ['required', 'string', 'max:50', 'regex:/^[\pL\s\'-]+$/u'],
            'apellido' => ['required', 'string', 'max:50', 'regex:/^[\pL\s\'-]+$/u'],
            'dni' => ['required', 'digits:8', Rule::unique('persona', 'dni')->ignore($persona->id_persona, 'id_persona')],
            'fecha_nacimiento' => ['nullable', 'date'],
            'telefono' => ['nullable', 'string', 'max:15', 'regex:/^[0-9+\-\s()]+$/'],
            'localidad' => ['nullable', 'string', 'max:50'],
            'email' => ['required', new EmailValido, 'max:100', Rule::unique('usuario', 'email')->ignore($persona->usuario?->id_usuario, 'id_usuario')],
        ]);

        $email = $datos['email'];
        unset($datos['email']);

        $emailAnterior = $persona->usuario?->email;
        $cambioEmail = $emailAnterior && $emailAnterior !== $email;

        $persona->update($datos);
        $persona->usuario?->update(['email' => $email]);

        // "Enviar código" (en vez de "Guardar"): además de guardar, le manda al
        // alumno el mismo código de 6 dígitos que usa "Recuperar contraseña",
        // ya para el correo nuevo — así puede entrar sin depender del viejo
        // (típico caso: perdió el acceso a la cuenta de correo anterior).
        if ($request->input('accion') === 'enviar_codigo' && $cambioEmail) {
            $codigo = (string) random_int(100000, 999999);

            DB::table('password_resets')->updateOrInsert(
                ['email' => $email],
                ['token' => Hash::make($codigo), 'created_at' => now()]
            );

            try {
                Mail::to($email)->send(new CodigoRecuperacionMail($codigo));
                $aviso = "Se actualizaron los datos y se envió correctamente el código de acceso a {$email}. Decile al alumno que lo ingrese en \"Recuperar contraseña\" para poner una clave nueva.";
            } catch (\Throwable $e) {
                report($e);
                $aviso = "Se actualizaron los datos, pero no se pudo enviar el código a {$email}: avisale al alumno que use \"Recuperar contraseña\" para pedirlo de nuevo.";
            }

            return back()->with('status', $aviso);
        }

        return back()->with('status', "Se actualizaron los datos de {$persona->nombre} {$persona->apellido}.");
    }

    // Corrección de la situación académica (año lectivo, año que cursa, turno)
    // cargada de forma errónea en la inscripción a la carrera.
    public function actualizarSituacionAcademica(Request $request, Persona $persona): RedirectResponse
    {
        $data = $request->validate([
            'id_carrera' => ['required', 'exists:carrera,id_carrera'],
            'anio_cursada_id' => ['required', 'exists:anio_cursada,id_anio_cursada'],
            'anio_lectivo_id' => ['required', 'exists:anio_lectivo,id_anio_lectivo'],
            'turno_cursada_id' => ['required', 'exists:turno_cursada,id_turno_cursada'],
        ]);

        $inscripcion = $this->inscripcionDe($persona, (int) $data['id_carrera'], null);
        abort_unless($inscripcion, 404);

        $this->validarTurnoDeCarrera($data['id_carrera'], $data['turno_cursada_id']);

        $inscripcion->update([
            'id_anio_cursada' => $data['anio_cursada_id'],
            'id_anio_lectivo' => $data['anio_lectivo_id'],
            'id_turno_cursada' => $data['turno_cursada_id'],
        ]);

        return back()->with('status', "Se actualizó la situación académica de {$persona->nombre} {$persona->apellido}.");
    }

    /**
     * Borrado definitivo (a diferencia de "Dar de baja", que es reversible):
     * solo Dirección puede hacerlo, y no se permite si el alumno tiene notas
     * cargadas en algún acta de examen — esas son registros oficiales que no
     * se pueden perder (para esos casos corresponde "Dar de baja").
     */
    public function destroy(Request $request, Persona $persona): RedirectResponse
    {
        abort_unless($request->user()->accedeADireccion(), 403, 'Solo Dirección puede eliminar definitivamente a un alumno.');

        if (DetalleActa::where('id_persona_alumno', $persona->id_persona)->exists()) {
            return back()->withErrors(['eliminar' => 'No se puede eliminar: tiene notas cargadas en un acta de examen. Usá "Dar de baja" en su lugar.']);
        }

        $nombreCompleto = "{$persona->nombre} {$persona->apellido}";

        try {
            DB::transaction(function () use ($persona) {
                foreach ($persona->documentacion()->whereNotNull('archivo_path')->get() as $documento) {
                    Storage::disk('local')->delete($documento->archivo_path);
                }

                ControlDocumentacion::where('id_persona_alumno', $persona->id_persona)->delete();
                CuotaAlumno::where('id_persona_alumno', $persona->id_persona)->delete();
                MatriculaAlumno::where('id_persona_alumno', $persona->id_persona)->delete();
                HistorialAlumno::where('id_persona_alumno', $persona->id_persona)->delete();
                Equivalencia::where('id_persona_alumno', $persona->id_persona)->delete();
                InscripcionMesa::where('id_persona_alumno', $persona->id_persona)->delete();
                FichaRespuesta::where('id_persona_alumno', $persona->id_persona)->delete();
                DB::table('seguimiento_alumno')->where('id_persona_alumno', $persona->id_persona)->delete();
                InscripcionCarrera::where('id_persona_alumno', $persona->id_persona)->delete();

                // Si además es docente (mismo DNI, otro rol) la persona se queda:
                // solo se borra lo de alumno y su usuario de alumno.
                if ($persona->profesor) {
                    if ($persona->usuario?->rol?->nombre_rol === 'Alumno') {
                        $persona->usuario->delete();
                    }
                } else {
                    $persona->delete(); // en cascada (a nivel de BD): borra su usuario y sus comunicaciones
                }
            });
        } catch (\Illuminate\Database\QueryException $e) {
            report($e);

            return back()->withErrors(['eliminar' => 'No se pudo eliminar: tiene otros registros vinculados en el sistema que lo impiden.']);
        }

        return redirect()->route('admin.alumnos.index')
            ->with('status', "Se eliminó definitivamente a {$nombreCompleto} y todos sus datos del sistema.");
    }

    public function promoverAnio(Request $request, Persona $persona): RedirectResponse
    {
        $progreso = $this->progresoPromocion($persona, $request->integer('id_carrera') ?: null);

        abort_unless($progreso, 404, 'Este alumno no tiene una inscripción activa, o ya está en el último año del plan.');

        if (! $progreso['puede']) {
            return back()->withErrors([
                'promocion' => "No se puede promover: tiene {$progreso['aprobadas']} de {$progreso['total']} materias de su año aprobadas (hace falta la mayoría).",
            ]);
        }

        $progreso['inscripcion']->update(['id_anio_cursada' => $progreso['proximoAnio']->id_anio_cursada]);

        return back()->with('status', "Se promovió a {$persona->nombre} {$persona->apellido} a {$progreso['proximoAnio']->nombre_anio}.");
    }

    public function actualizarPlazoRegularidad(Request $request, Persona $persona, HistorialAlumno $historial): RedirectResponse
    {
        abort_unless($historial->id_persona_alumno === $persona->id_persona, 404);

        $data = $request->validate([
            'anios_plazo_regularidad' => ['nullable', 'integer', 'min:1', 'max:5'],
        ]);

        $historial->update($data);

        return back()->with('status', 'Plazo de regularidad actualizado correctamente.');
    }

    public function materias(Request $request, Persona $persona): View
    {
        $inscripcion = $this->inscripcionDe($persona, $request->integer('carrera') ?: null);

        abort_unless($inscripcion, 404, 'El alumno no tiene una inscripción a carrera activa.');

        // A diferencia del autoservicio del alumno, acá se listan TODAS las
        // materias de la carrera (no solo las del año/cuatrimestre actual):
        // secretaría necesita poder inscribir en casos excepcionales
        // (recursada, materias de otro año, etc.), por eso el bloqueo se
        // muestra solo como aviso, no impide tildar la materia.
        $anioLectivoActivo = AnioLectivo::activo();
        $historial = $persona->historialAlumno()->with('condicion', 'anioLectivo')->get();

        $materias = $inscripcion->materiasDelPlan()
            ->where('activa', true)
            ->with(['nombreMateria', 'anioCursada', 'periodo', 'requisitos'])
            ->get()
            ->sortBy(['id_anio_cursada', 'nombre'])
            ->map(function (Materia $materia) use ($persona, $historial, $anioLectivoActivo) {
                // La última cursada de la materia (la del año más reciente).
                $ultima = $historial->where('id_materia', $materia->id_materia)
                    ->sortBy(fn ($h) => [$h->anioLectivo?->anio ?? 0, $h->id_historial])->last();

                // Ya la cursó: se puede anotar para RECURSARLA si quedó Libre,
                // con final desaprobado o con la regularidad vencida.
                $motivoNoRecursa = $ultima && $anioLectivoActivo
                    ? $materia->motivoNoPuedeRecursar($persona, $anioLectivoActivo->id_anio_lectivo)
                    : null;

                return [
                    'materia' => $materia,
                    'bloqueo' => $materia->bloqueoParaCursar($persona),
                    'aviso' => $materia->avisoParaCursar($persona),
                    'yaCursando' => $ultima,
                    'puedeRecursar' => $ultima && $anioLectivoActivo && $motivoNoRecursa === null,
                ];
            });

        return view('admin.alumnos.materias', [
            'alumno' => $persona,
            'inscripcion' => $inscripcion,
            'materias' => $materias,
            'anioLectivoActivo' => $anioLectivoActivo,
        ]);
    }

    public function materiasStore(Request $request, Persona $persona): RedirectResponse
    {
        $inscripcion = $this->inscripcionDe($persona, $request->integer('id_carrera') ?: null);

        abort_unless($inscripcion, 404);

        $data = $request->validate([
            'materias' => ['required_without:recursar', 'array'],
            'materias.*' => ['integer', Rule::exists('materia', 'id_materia')->where('id_plan_estudio', $inscripcion->id_plan_estudio)],
            // Materias que ya cursó y vuelve a cursar (varias a la vez).
            'recursar' => ['required_without:materias', 'array'],
            'recursar.*' => ['integer', Rule::exists('materia', 'id_materia')->where('id_plan_estudio', $inscripcion->id_plan_estudio)],
        ], [
            'materias.required_without' => 'Tildá al menos una materia para cursar o para recursar.',
            'recursar.required_without' => 'Tildá al menos una materia para cursar o para recursar.',
        ]);
        $data['materias'] ??= [];
        $data['recursar'] = array_values(array_diff($data['recursar'] ?? [], $data['materias']));

        $anioLectivoActivo = AnioLectivo::activo();
        abort_unless($anioLectivoActivo, 500, 'No hay un año lectivo activo configurado.');

        $idCondicionCursando = CondicionAlumno::where('nombre_condicion', 'Cursando')->value('id_condicion');
        $yaInscriptas = $persona->historialAlumno()->pluck('id_materia');
        $idsNuevas = array_diff($data['materias'], $yaInscriptas->all());

        // El bloqueo (correlativa pendiente, matrícula, documentación, etc.)
        // es informativo en esta pantalla: secretaría puede inscribir igual
        // en casos excepcionales (recursada, materias de otro año). Pero
        // para que no pase desapercibido, exigimos una confirmación
        // explícita antes de guardar si hay alguna materia bloqueada.
        // Recursadas: cada una tiene que cumplir las reglas (la cursó antes y
        // quedó Libre, con final desaprobado o con la regularidad vencida).
        $materiasRecursar = Materia::with('nombreMateria')->whereIn('id_materia', $data['recursar'])->get();
        $erroresRecursar = $materiasRecursar
            ->map(fn (Materia $materia) => ($motivo = $materia->motivoNoPuedeRecursar($persona, $anioLectivoActivo->id_anio_lectivo)) ? "{$materia->nombre}: {$motivo}" : null)
            ->filter();

        if ($erroresRecursar->isNotEmpty()) {
            return back()->withErrors(['recursar' => 'No se puede recursar: ' . $erroresRecursar->implode(' · ')])->withInput();
        }

        $materiasBloqueadas = Materia::whereIn('id_materia', array_merge($idsNuevas, $data['recursar']))
            ->with(['anioCursada', 'requisitos'])
            ->get()
            ->map(fn (Materia $materia) => ['materia' => $materia, 'bloqueo' => $materia->bloqueoParaCursar($persona)])
            ->filter(fn (array $item) => $item['bloqueo']);

        if ($materiasBloqueadas->isNotEmpty() && ! $request->boolean('confirmar_bloqueo')) {
            $detalle = $materiasBloqueadas->map(fn (array $item) => "{$item['materia']->nombre} ({$item['bloqueo']})")->implode(' · ');

            return back()->withErrors([
                'confirmar_bloqueo' => "Hay materias con bloqueo pendiente: {$detalle}. Tildá \"Confirmar inscripción igual\" para inscribirlas de todas formas.",
            ])->withInput();
        }

        $idCondicionRecursando = CondicionAlumno::where('nombre_condicion', CondicionAlumno::RECURSANDO)->value('id_condicion');
        $inscriptas = 0;

        DB::transaction(function () use ($persona, $idsNuevas, $materiasRecursar, $anioLectivoActivo, $idCondicionCursando, $idCondicionRecursando, &$inscriptas) {
            foreach ($idsNuevas as $idMateria) {
                HistorialAlumno::create([
                    'id_persona_alumno' => $persona->id_persona,
                    'id_materia' => $idMateria,
                    'id_anio_lectivo' => $anioLectivoActivo->id_anio_lectivo,
                    'id_condicion' => $idCondicionCursando,
                    'fecha_ultima_modificacion' => now(),
                ]);
                $inscriptas++;
            }

            // Al guardarse, la inscripción a la carrera pasa sola a "Recursante".
            foreach ($materiasRecursar as $materia) {
                HistorialAlumno::create([
                    'id_persona_alumno' => $persona->id_persona,
                    'id_materia' => $materia->id_materia,
                    'id_anio_lectivo' => $anioLectivoActivo->id_anio_lectivo,
                    'id_condicion' => $idCondicionRecursando,
                    'fecha_ultima_modificacion' => now(),
                ]);
            }
        });

        $partes = array_filter([
            $inscriptas ? "{$inscriptas} materia(s) para cursar" : null,
            $materiasRecursar->isNotEmpty() ? $materiasRecursar->count() . ' para recursar (' . $materiasRecursar->pluck('nombre')->implode(', ') . ')' : null,
        ]);

        return back()->with('status', 'Se inscribió al alumno a ' . ($partes ? implode(' y ', $partes) : 'ninguna materia nueva') . '.');
    }

    public function actualizarCondicionHistorial(Request $request, Persona $persona, HistorialAlumno $historial): RedirectResponse
    {
        abort_unless($historial->id_persona_alumno === $persona->id_persona, 404);

        // Una materia ya cargada en el historial queda bloqueada: solo
        // Dirección la puede rectificar, y con motivo (ver HistorialPrevioController::update).
        abort_unless($request->user()->accedeADireccion(), 403, 'Esta materia ya está cargada: solo Dirección puede rectificarla.');

        $data = $request->validate([
            'id_condicion' => ['required', 'exists:condicion_alumno,id_condicion'],
            'nota_cursada' => ['nullable', 'integer', 'between:1,10'],
            'libro' => ['nullable', 'string', 'max:20'],
            'folio' => ['nullable', 'string', 'max:20'],
            'motivo' => ['required', 'string', 'min:5', 'max:500'],
        ], [
            'nota_cursada.integer' => 'La nota tiene que ser un número entero del 1 al 10, sin decimales.',
            'motivo.required' => 'Para rectificar una materia ya cargada hace falta indicar el motivo.',
            'motivo.min' => 'El motivo es muy corto: contá brevemente por qué se rectifica.',
        ]);

        $condicionNombre = CondicionAlumno::find($data['id_condicion'])?->nombre_condicion;

        // Mismos rangos que al cargar el historial: Promocionada de 7 a 10,
        // Final Aprobado y Equivalencia de 4 a 10, Final Desaprobado de 1 a 3.
        if ($rango = CondicionAlumno::RANGO_NOTA[$condicionNombre] ?? null) {
            $nota = (float) ($data['nota_cursada'] ?? 0);

            if ($nota < $rango[0] || $nota > $rango[1]) {
                return back()->withErrors(['nota_cursada' => 'Para "' . CondicionAlumno::etiqueta($condicionNombre) . "\" la nota tiene que ser de {$rango[0]} a {$rango[1]}."]);
            }
        }

        if ($condicionNombre === 'Libre' && $data['nota_cursada'] !== null && (float) $data['nota_cursada'] >= 4) {
            return back()->withErrors(['nota_cursada' => 'No se puede guardar la materia como Libre con una nota de aprobación (4 o más).']);
        }

        Auditor::conMotivo($data['motivo']);

        $historial->update([
            'id_condicion' => $data['id_condicion'],
            'nota_cursada' => $data['nota_cursada'] ?? null,
            'libro' => $data['libro'] ?? null,
            'folio' => $data['folio'] ?? null,
            'fecha_ultima_modificacion' => now(),
        ]);

        return back()->with('status', 'Condición académica actualizada correctamente.');
    }

    /**
     * Cuántas materias de SU año (de su carrera) tiene aprobadas un alumno,
     * y si eso le alcanza (mayoría) para promoverlo al año siguiente del plan.
     * Null = no tiene inscripción activa, o ya está en el último año (no hay
     * a dónde promoverlo).
     */
    private function progresoPromocion(Persona $persona, ?int $idCarrera = null): ?array
    {
        $inscripcion = $this->inscripcionDe($persona, $idCarrera);

        // Sin año de cursada cargado no hay desde dónde promover (inscripciones viejas lo tienen vacío).
        if (! $inscripcion || ! $inscripcion->id_anio_cursada) {
            return null;
        }

        $proximoAnio = AnioCursada::where('id_anio_cursada', '>', $inscripcion->id_anio_cursada)
            ->orderBy('id_anio_cursada')
            ->first();

        if (! $proximoAnio) {
            return null;
        }

        $total = $inscripcion->materiasDelPlan()
            ->where('id_anio_cursada', $inscripcion->id_anio_cursada)
            ->where('activa', true)
            ->count();

        $idsAprobada = CondicionAlumno::whereIn('nombre_condicion', CondicionAlumno::APROBADA)->pluck('id_condicion');

        $aprobadas = HistorialAlumno::where('id_persona_alumno', $persona->id_persona)
            ->whereIn('id_condicion', $idsAprobada)
            ->whereHas('materia', fn ($q) => $q
                ->where('id_carrera', $inscripcion->id_carrera)
                ->where('id_anio_cursada', $inscripcion->id_anio_cursada))
            ->distinct('id_materia')
            ->count('id_materia');

        return [
            'inscripcion' => $inscripcion,
            'proximoAnio' => $proximoAnio,
            'total' => $total,
            'aprobadas' => $aprobadas,
            'puede' => $total > 0 && $aprobadas > ($total / 2),
        ];
    }

    private function generarClave(string $dni): string
    {
        $ultimosCuatro = substr($dni, -4);
        // 8 caracteres alfanuméricos random (~2×10^12 combinaciones) en vez de 3,
        // para que la clave inicial no sea fuerza-bruteable en combinación con el DNI.
        $codigo = strtoupper(Str::random(8));

        return "ISG-{$ultimosCuatro}-{$codigo}";
    }
}
