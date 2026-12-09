<?php

namespace App\Http\Controllers\Admin;

use App\Rules\EmailValido;
use App\Http\Controllers\Controller;
use App\Models\AnioLectivo;
use App\Models\AsignacionProfesorMateria;
use App\Models\Carrera;
use App\Models\EspecialidadProfesor;
use App\Models\Materia;
use App\Models\Persona;
use App\Models\Profesor;
use App\Models\Localidad;
use App\Models\Provincia;
use App\Models\Titulo;
use App\Support\Cuil;
use App\Support\CorteActivo;
use App\Support\PersonaPorDni;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ProfesorController extends Controller
{
    public function index(Request $request): View
    {
        $anioLectivo = CorteActivo::actual() ?? AnioLectivo::orderByDesc('anio')->first();

        $profesores = Profesor::with('persona', 'especialidades')->get()->sortBy('apellido');

        $profesoresPaginados = Profesor::with('persona.localidadDomicilio', 'especialidades', 'titulos')
            ->join('persona', 'persona.id_persona', '=', 'profesor.id_persona')
            ->orderByDesc('profesor.id_profesor')
            ->select('profesor.*')
            ->paginate(15, ['*'], 'pagina_profesores')
            ->withQueryString();

        return view('admin.profesores.index', [
            'profesores' => $profesores,
            'profesoresPaginados' => $profesoresPaginados,
            'profesoresActivos' => $profesores->where('activo', true),
            'carreras' => Carrera::orderBy('nombre_carrera')->get(),
            'aniosLectivos' => AnioLectivo::orderByDesc('anio')->get(),
            'anioLectivo' => $anioLectivo,
            'especialidades' => EspecialidadProfesor::withCount('profesores')->orderBy('nombre_especialidad')->get(),
            'titulosCatalogo' => Titulo::orderBy('nombre')->get(),
            'provincias' => Provincia::with('localidades')->orderBy('nombre')->get(),
        ] + $this->datosAsignacionWizard());
    }

    public function show(Profesor $profesor): View
    {
        $profesor->load('persona.localidadDomicilio', 'especialidades', 'titulos');

        $designaciones = $profesor->asignaciones()
            ->with('materia.nombreMateria', 'materia.carrera', 'materia.anioCursada')
            ->orderByDesc('id_asignacion')
            ->get();

        return view('admin.profesores.show', [
            'profesor' => $profesor,
            'designaciones' => $designaciones,
            'aniosLectivos' => AnioLectivo::orderByDesc('anio')->get(),
            'anioLectivo' => CorteActivo::actual() ?? AnioLectivo::orderByDesc('anio')->first(),
        ] + $this->datosAsignacionWizard());
    }

    /**
     * Datos para el Paso 4 (Asignación) del alta/edición de profesor:
     * carreras y materias agrupadas por carrera, para elegir qué materias
     * va a dictar — las mismas que se designan en Designaciones.
     */
    private function datosAsignacionWizard(): array
    {
        $materias = Materia::with('nombreMateria', 'carrera', 'anioCursada', 'plan')
            ->where('activa', true)
            ->orderBy('id_carrera')->orderBy('id_anio_cursada')->orderBy('numero_orden')
            ->get()
            ->filter(fn ($m) => $m->plan?->estado() !== 'Caducado');

        // Quién tiene designada cada materia (no práctica) en cada año lectivo, para no
        // ofrecerla como disponible a otro profesor mientras siga ocupada.
        $ocupacion = AsignacionProfesorMateria::vigentes()
            ->with('profesor')
            ->get()
            ->groupBy(fn ($d) => $d->id_materia . '-' . $d->id_anio_lectivo)
            ->map(fn ($designaciones) => $designaciones->map(fn ($d) => [
                'id_profesor' => $d->id_profesor,
                'nombre' => "{$d->profesor->apellido}, {$d->profesor->nombre}",
            ]));

        return [
            'carrerasAsignacion' => Carrera::orderBy('nombre_carrera')->get(),
            'materiasPorCarreraAsignacion' => $materias->groupBy('id_carrera'),
            'ocupacionMaterias' => $ocupacion,
        ];
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'dni' => ['required', 'digits:8'],
            'nombre' => ['required', 'string', 'max:25', 'regex:/^[\pL\s\'-]+$/u'],
            'apellido' => ['required', 'string', 'max:25', 'regex:/^[\pL\s\'-]+$/u'],
            'email' => ['nullable', new EmailValido, 'max:25', 'unique:profesor,email'],
            'id_especialidad' => ['required', 'array', 'min:1'],
            'id_especialidad.*' => ['exists:especialidad_profesor,id_especialidad'],
        ] + $this->reglasFicha(null) + $this->reglasAsignacion(), $this->mensajesFicha());
        $this->validarCuil($data);

        // Si la persona ya está cargada con otra función (ej. es secretaria),
        // se la reutiliza: mismo DNI, una sola persona, varios roles.
        $persona = PersonaPorDni::existente($data['dni'], $data['apellido']);

        if ($persona?->profesor) {
            return back()->withInput()->withErrors(['dni' => "{$persona->apellido}, {$persona->nombre} ya está cargado/a como docente."]);
        }

        $persona = DB::transaction(function () use ($data, $persona) {
            if ($persona) {
                $persona->update($this->datosPersona($data));
            } else {
                $persona = Persona::create([
                    'dni' => $data['dni'],
                    'nombre' => $data['nombre'],
                    'apellido' => $data['apellido'],
                ] + $this->datosPersona($data));
            }

            $profesor = Profesor::create([
                'id_persona' => $persona->id_persona,
                'email' => $data['email'] ?? null,
            ] + $this->datosFicha($data));

            $profesor->especialidades()->sync($data['id_especialidad']);
            $this->guardarTitulos($profesor, $data);
            $this->guardarAsignaciones($data, $profesor);

            return $persona;
        });

        $otras = PersonaPorDni::funciones($persona->fresh());
        $otras = array_diff($otras, ['Docente']);

        return back()->with('status', 'Profesor agregado correctamente.' . ($otras ? ' Se vinculó con su usuario de ' . implode(', ', $otras) . ' (mismo DNI).' : ''));
    }

    public function update(Request $request, Profesor $profesor): RedirectResponse
    {
        $data = $request->validate([
            'dni' => ['required', 'digits:8', 'unique:persona,dni,' . $profesor->id_persona . ',id_persona'],
            'nombre' => ['required', 'string', 'max:50', 'regex:/^[\pL\s\'-]+$/u'],
            'apellido' => ['required', 'string', 'max:50', 'regex:/^[\pL\s\'-]+$/u'],
            'email' => ['nullable', new EmailValido, 'max:100', 'unique:profesor,email,' . $profesor->id_profesor . ',id_profesor'],
            'id_especialidad' => ['required', 'array', 'min:1'],
            'id_especialidad.*' => ['exists:especialidad_profesor,id_especialidad'],
        ] + $this->reglasFicha($profesor ?? null) + $this->reglasAsignacion(), $this->mensajesFicha());
        $this->validarCuil($data);

        DB::transaction(function () use ($data, $profesor) {
            $profesor->persona->update([
                'dni' => $data['dni'],
                'nombre' => $data['nombre'],
                'apellido' => $data['apellido'],
            ] + $this->datosPersona($data));

            $profesor->update($this->datosFicha($data));

            $profesor->especialidades()->sync($data['id_especialidad']);
            $this->guardarTitulos($profesor, $data);
            $this->guardarAsignaciones($data, $profesor);
        });

        return back()->with('status', 'Profesor actualizado correctamente.');
    }

    // ---------- Paso 4: Asignación (carrera + materia que va a dictar) ----------

    private function reglasAsignacion(): array
    {
        return [
            'id_anio_lectivo_asignacion' => ['nullable', 'exists:anio_lectivo,id_anio_lectivo'],
            'fecha_alta_asignacion' => ['nullable', 'date'],
            'asignaciones' => ['nullable', 'array'],
            'asignaciones.*.id_materia' => ['nullable', 'exists:materia,id_materia'],
            'asignaciones.*.tipo' => ['nullable', Rule::in(AsignacionProfesorMateria::TIPOS)],
        ];
    }

    /**
     * Carga, en la misma alta/edición del profesor, una designación por cada
     * materia elegida en el Paso 4 — reutilizando las mismas reglas de
     * negocio que la pantalla Designaciones (un solo docente por materia,
     * salvo prácticas), para no duplicarlas. Las filas sin materia elegida
     * se ignoran (el paso es opcional).
     */
    private function guardarAsignaciones(array $data, Profesor $profesor): void
    {
        $filas = array_filter($data['asignaciones'] ?? [], fn ($fila) => ! empty($fila['id_materia']));

        if (! $filas) {
            return;
        }

        if (empty($data['id_anio_lectivo_asignacion'])) {
            throw ValidationException::withMessages(['id_anio_lectivo_asignacion' => 'Elegí el año lectivo para asignarle materias en el Paso 4.']);
        }

        $designacionController = new DesignacionController();

        foreach ($filas as $fila) {
            $designacionController->crear([
                'id_profesor' => $profesor->id_profesor,
                'id_materia' => $fila['id_materia'],
                'id_anio_lectivo' => $data['id_anio_lectivo_asignacion'],
                'tipo' => $fila['tipo'] ?? AsignacionProfesorMateria::TIPOS[0],
                'activa' => true,
                'fecha_alta' => $data['fecha_alta_asignacion'] ?? now()->toDateString(),
                'fecha_baja' => null,
                'resolucion_numero' => null,
            ], new AsignacionProfesorMateria());
        }
    }

    // ---------- Ficha del docente: CUIL, sexo, fecha de ingreso y títulos ----------

    private function reglasFicha(?Profesor $profesor): array
    {
        return [
            'cuil' => ['nullable', 'digits:11', Rule::unique('profesor', 'cuil')->ignore($profesor?->id_profesor, 'id_profesor')],
            'sexo' => ['required', Rule::in(array_keys(Profesor::SEXOS))],
            'fecha_ingreso' => ['nullable', 'date', 'after_or_equal:1950-01-01', 'before_or_equal:today'],
            'fecha_nacimiento' => ['required', 'date', 'before:-20 years', 'after:-75 years'],
            'telefono' => ['nullable', 'regex:/^\d{7,15}$/'],
            'direccion' => ['nullable', 'string', 'max:40', 'regex:/^[\pL0-9\s]+$/u'],
            'id_localidad' => ['required', 'exists:localidad,id_localidad'],
            'titulos' => ['required', 'array', 'min:1', 'max:10'],
            'titulos.*' => ['exists:titulo,id_titulo'],
        ];
    }

    private function mensajesFicha(): array
    {
        return [
            'cuil.digits' => 'El CUIL tiene que tener 11 números, sin guiones.',
            'cuil.unique' => 'Ese CUIL ya está cargado en otro docente.',
            'sexo.required' => 'Elegí el sexo.',
            'fecha_ingreso.before_or_equal' => 'La fecha de ingreso no puede ser futura.',
            'fecha_nacimiento.required' => 'Cargá la fecha de nacimiento.',
            'fecha_nacimiento.before' => 'Revisá la fecha de nacimiento: tiene que tener al menos 20 años.',
            'fecha_nacimiento.after' => 'Revisá la fecha de nacimiento: no puede tener más de 75 años.',
            'direccion.max' => 'El domicilio puede tener hasta 40 caracteres.',
            'direccion.regex' => 'El domicilio solo puede tener letras, números y espacios.',
            'telefono.regex' => 'El teléfono tiene que tener entre 7 y 15 números, sin espacios ni guiones.',
            'id_localidad.required' => 'Elegí la provincia y la localidad del domicilio.',
            'titulos.required' => 'Agregá al menos un título.',
        ];
    }

    // El CUIL tiene que corresponder al DNI y tener bien el dígito verificador.
    private function validarCuil(array $data): void
    {
        if (! empty($data['cuil']) && ($error = Cuil::error($data['cuil'], $data['dni']))) {
            throw ValidationException::withMessages(['cuil' => $error]);
        }
    }

    private function datosFicha(array $data): array
    {
        return [
            'cuil' => $data['cuil'] ?? null,
            'sexo' => $data['sexo'] ?? null,
            'fecha_ingreso' => $data['fecha_ingreso'] ?? null,
        ];
    }

    // Títulos elegidos del catálogo (reemplaza los anteriores).
    private function guardarTitulos(Profesor $profesor, array $data): void
    {
        $profesor->titulos()->sync($data['titulos'] ?? []);
    }

    // Contacto y domicilio de la persona (la localidad también se guarda como texto).
    private function datosPersona(array $data): array
    {
        return [
            'fecha_nacimiento' => $data['fecha_nacimiento'] ?? null,
            'telefono' => $data['telefono'] ?? null,
            'direccion' => $data['direccion'] ?? null,
            'id_localidad' => $data['id_localidad'],
            'localidad' => Localidad::find($data['id_localidad'])?->nombre,
        ];
    }

    // ---------- Botones "+" del formulario: crean sin salir de la pantalla ----------

    public function storeTitulo(Request $request): JsonResponse
    {
        $data = $request->validate([
            'nombre' => ['required', 'string', 'max:150', 'unique:titulo,nombre'],
        ], ['nombre.unique' => 'Ese título ya existe: elegilo de la lista.']);

        return response()->json(['titulo' => Titulo::create(['nombre' => trim($data['nombre'])])]);
    }

    public function updateTitulo(Request $request, Titulo $titulo): JsonResponse
    {
        $data = $request->validate([
            'nombre' => ['required', 'string', 'max:150', Rule::unique('titulo', 'nombre')->ignore($titulo->id_titulo, 'id_titulo')],
        ], ['nombre.unique' => 'Ese título ya existe: elegilo de la lista.']);

        $titulo->update(['nombre' => trim($data['nombre'])]);

        return response()->json(['titulo' => $titulo]);
    }

    public function destroyTitulo(Titulo $titulo): JsonResponse
    {
        if ($titulo->profesores()->exists()) {
            return response()->json(['message' => 'No se puede eliminar: hay profesores con este título cargado. Sacáselo primero a esos profesores.'], 422);
        }

        $titulo->delete();

        return response()->json(['status' => 'Título eliminado.']);
    }

    public function storeProvincia(Request $request): JsonResponse
    {
        $data = $request->validate(['nombre' => ['required', 'string', 'max:60', 'unique:provincia,nombre']],
            ['nombre.unique' => 'Esa provincia ya existe.']);

        return response()->json(['provincia' => Provincia::create(['nombre' => trim($data['nombre'])])]);
    }

    public function updateProvincia(Request $request, Provincia $provincia): JsonResponse
    {
        $data = $request->validate([
            'nombre' => ['required', 'string', 'max:60', Rule::unique('provincia', 'nombre')->ignore($provincia->id_provincia, 'id_provincia')],
        ], ['nombre.unique' => 'Esa provincia ya existe.']);

        $provincia->update(['nombre' => trim($data['nombre'])]);

        return response()->json(['provincia' => $provincia]);
    }

    public function storeLocalidad(Request $request): JsonResponse
    {
        $data = $request->validate([
            'id_provincia' => ['required', 'exists:provincia,id_provincia'],
            'nombre' => ['required', 'string', 'max:80',
                Rule::unique('localidad', 'nombre')->where('id_provincia', $request->input('id_provincia'))],
        ], ['nombre.unique' => 'Esa localidad ya existe en la provincia.']);

        return response()->json(['localidad' => Localidad::create(['id_provincia' => $data['id_provincia'], 'nombre' => trim($data['nombre'])])]);
    }

    public function updateLocalidad(Request $request, Localidad $localidad): JsonResponse
    {
        $data = $request->validate([
            'nombre' => ['required', 'string', 'max:80',
                Rule::unique('localidad', 'nombre')->where('id_provincia', $localidad->id_provincia)->ignore($localidad->id_localidad, 'id_localidad')],
        ], ['nombre.unique' => 'Esa localidad ya existe en la provincia.']);

        $localidad->update(['nombre' => trim($data['nombre'])]);

        return response()->json(['localidad' => $localidad]);
    }

    public function baja(Profesor $profesor): RedirectResponse
    {
        $profesor->update([
            'activo' => false,
            'id_secretario_baja' => Auth::user()->id_persona,
            'fecha_baja' => now(),
        ]);

        return back()->with('status', 'Profesor dado de baja.');
    }

    public function reactivar(Profesor $profesor): RedirectResponse
    {
        $profesor->update([
            'activo' => true,
            'id_secretario_reactiva' => Auth::user()->id_persona,
            'fecha_reactivacion' => now(),
        ]);

        return back()->with('status', 'Profesor reactivado.');
    }

    public function storeEspecialidad(Request $request): RedirectResponse|JsonResponse
    {
        $data = $request->validate([
            'nombre_especialidad' => ['required', 'string', 'max:120', 'unique:especialidad_profesor,nombre_especialidad'],
        ]);

        $especialidad = EspecialidadProfesor::create($data);

        if ($request->expectsJson()) {
            return response()->json(['status' => 'Especialidad agregada correctamente.', 'especialidad' => $especialidad]);
        }

        return back()->with('status', 'Especialidad agregada correctamente.');
    }

    public function updateEspecialidad(Request $request, EspecialidadProfesor $especialidad): RedirectResponse|JsonResponse
    {
        if ($especialidad->profesores()->exists()) {
            $mensaje = 'No se puede editar: hay profesores cargados con esta especialidad. Cambiales la especialidad primero.';

            if ($request->expectsJson()) {
                return response()->json(['message' => $mensaje], 422);
            }

            return back()->withErrors(['nombre_especialidad' => $mensaje]);
        }

        $data = $request->validate([
            'nombre_especialidad' => ['required', 'string', 'max:120', 'unique:especialidad_profesor,nombre_especialidad,' . $especialidad->id_especialidad . ',id_especialidad'],
        ]);

        $especialidad->update($data);

        if ($request->expectsJson()) {
            return response()->json(['status' => 'Especialidad actualizada correctamente.', 'especialidad' => $especialidad]);
        }

        return back()->with('status', 'Especialidad actualizada correctamente.');
    }

    public function destroyEspecialidad(Request $request, EspecialidadProfesor $especialidad): RedirectResponse|JsonResponse
    {
        if ($especialidad->profesores()->exists()) {
            $mensaje = 'No se puede eliminar: hay profesores cargados con esta especialidad. Cambiales la especialidad primero.';

            if ($request->expectsJson()) {
                return response()->json(['message' => $mensaje], 422);
            }

            return back()->withErrors(['nombre_especialidad' => $mensaje]);
        }

        $especialidad->delete();

        if ($request->expectsJson()) {
            return response()->json(['status' => 'Especialidad eliminada.']);
        }

        return back()->with('status', 'Especialidad eliminada.');
    }

}
