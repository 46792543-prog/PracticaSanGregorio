<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Materia extends Model
{
    use HasFactory;

    protected $table = 'materia';
    protected $primaryKey = 'id_materia';

    protected $fillable = [
        'id_carrera',
        'id_plan_estudio',
        'numero_orden',
        'id_anio_cursada',
        'id_periodo',
        'id_regimen',
        'id_nombre_materia',
        'version_plan',
        'activa',
        'horas_catedra',
        'precio_mensual',
        'cupof',
        'es_taller',
        'requiere_anios_previos_aprobados',
        'limite_aprobacion_dia',
        'limite_aprobacion_mes',
    ];

    protected $casts = [
        'activa' => 'boolean',
        'horas_catedra' => 'integer',
        'precio_mensual' => 'decimal:2',
        'es_taller' => 'boolean',
        'requiere_anios_previos_aprobados' => 'boolean',
        'limite_aprobacion_dia' => 'integer',
        'limite_aprobacion_mes' => 'integer',
    ];

    // Una hora cátedra dura 40 minutos.
    public const MINUTOS_HORA_CATEDRA = 40;

    // Horas cátedra pasadas a reloj: 4 h cátedra = "2 h 40 min".
    public function getHorasRelojAttribute(): ?string
    {
        if (! $this->horas_catedra) {
            return null;
        }

        $minutos = $this->horas_catedra * self::MINUTOS_HORA_CATEDRA;

        $horas = intdiv($minutos, 60);
        $resto = $minutos % 60;

        return trim(($horas ? "{$horas} h" : '') . ($resto ? " {$resto} min" : ''));
    }

    public function carrera(): BelongsTo
    {
        return $this->belongsTo(Carrera::class, 'id_carrera', 'id_carrera');
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(PlanEstudio::class, 'id_plan_estudio', 'id_plan_estudio');
    }

    public function anioCursada(): BelongsTo
    {
        return $this->belongsTo(AnioCursada::class, 'id_anio_cursada', 'id_anio_cursada');
    }

    public function periodo(): BelongsTo
    {
        return $this->belongsTo(PeriodoDictado::class, 'id_periodo', 'id_periodo');
    }

    public function regimen(): BelongsTo
    {
        return $this->belongsTo(RegimenAprobacion::class, 'id_regimen', 'id_regimen');
    }

    public function nombreMateria(): BelongsTo
    {
        return $this->belongsTo(NombreMateria::class, 'id_nombre_materia', 'id_nombre_materia');
    }

    public function getNombreAttribute()
    {
        return $this->nombreMateria->nombre ?? null;
    }

    public function historial(): HasMany
    {
        return $this->hasMany(HistorialAlumno::class, 'id_materia', 'id_materia');
    }

    public function mesasExamen(): HasMany
    {
        return $this->hasMany(MesaExamen::class, 'id_materia', 'id_materia');
    }

    public function asignaciones(): HasMany
    {
        return $this->hasMany(AsignacionProfesorMateria::class, 'id_materia', 'id_materia');
    }

    /**
     * Materias que esta materia necesita como correlativa.
     */
    public function requisitos(): BelongsToMany
    {
        return $this->belongsToMany(
            Materia::class,
            'correlativa',
            'id_materia_principal',
            'id_materia_requisito'
        )->withPivot('id_tipo_correlativa', 'requiere_regularizada', 'requiere_aprobada');
    }

    /**
     * Materias que tienen a esta materia como correlativa.
     */
    public function esRequisitoDe(): BelongsToMany
    {
        return $this->belongsToMany(
            Materia::class,
            'correlativa',
            'id_materia_requisito',
            'id_materia_principal'
        )->withPivot('id_tipo_correlativa', 'requiere_regularizada', 'requiere_aprobada');
    }

    /**
     * Devuelve TODAS las correlativas que el alumno todavía no cumple para
     * RENDIR esta materia (vacío si tiene todas cumplidas) — así se le puede
     * avisar de una sola vez qué le falta, en vez de ir descubriéndolas de a
     * una por vez. Para rendir solo importa la columna "requiere_aprobada"
     * del plan de estudios: una correlativa marcada solo como
     * "requiere_regularizada" es un requisito para CURSAR (ver
     * correlativaFaltanteParaCursar()), no bloquea el examen final.
     */
    public function correlativasFaltantes(Persona $alumno): \Illuminate\Support\Collection
    {
        $requisitosParaRendir = $this->requisitos->filter(fn ($requisito) => $requisito->pivot->requiere_aprobada);

        $historialPorMateria = $alumno->historialAlumno()
            ->whereIn('id_materia', $requisitosParaRendir->pluck('id_materia'))
            ->get()
            ->keyBy('id_materia');

        return $requisitosParaRendir->reject(function ($requisito) use ($historialPorMateria) {
            $condicionNombre = $historialPorMateria->get($requisito->id_materia)?->condicion?->nombre_condicion;

            return CondicionAlumno::esAprobada($condicionNombre);
        })->values();
    }

    /**
     * Igual que correlativasFaltantes() pero solo evalúa el requisito "para cursar"
     * (columna requiere_regularizada), ignorando requiere_aprobada que es para rendir.
     */
    public function correlativaFaltanteParaCursar(Persona $alumno): ?Materia
    {
        $historialPorMateria = $alumno->historialAlumno()
            ->whereIn('id_materia', $this->requisitos->pluck('id_materia'))
            ->get()
            ->keyBy('id_materia');

        foreach ($this->requisitos as $requisito) {
            if (! $requisito->pivot->requiere_regularizada) {
                continue;
            }

            $historial = $historialPorMateria->get($requisito->id_materia);
            $condicionNombre = $historial?->condicion?->nombre_condicion;
            $regularVigente = CondicionAlumno::esRegular($condicionNombre) && ! ($historial?->regularidad_vencida ?? false);

            if (! (CondicionAlumno::esAprobada($condicionNombre) || $regularVigente)) {
                return $requisito;
            }
        }

        return null;
    }

    /**
     * Historial del alumno para esta materia puntual (el más reciente, por si
     * la recursó en más de un año lectivo).
     */
    public function historialDe(Persona $alumno): ?HistorialAlumno
    {
        return $alumno->historialAlumno()
            ->where('id_materia', $this->id_materia)
            ->latest('id_anio_lectivo')
            ->first();
    }

    // La misma materia en todos los planes de la carrera (mismo nombre del
    // catálogo): así, si el alumno cambia de plan, su historial del plan
    // viejo sigue contando (cursada previa y veces recursada).
    public function idsEquivalentes(): \Illuminate\Support\Collection
    {
        return self::where('id_carrera', $this->id_carrera)
            ->where('id_nombre_materia', $this->id_nombre_materia)
            ->pluck('id_materia');
    }

    // Cuántas veces la recursó (en cualquier plan).
    public function vecesRecursada(Persona $alumno): int
    {
        return $alumno->historialAlumno()
            ->whereIn('id_materia', $this->idsEquivalentes())
            ->whereHas('condicion', fn ($q) => $q->where('nombre_condicion', CondicionAlumno::RECURSANDO))
            ->count();
    }

    // Reglas para cargarla como "Recursando" en un año lectivo. Devuelve el
    // motivo si NO puede, o null si puede. Mira esta materia y la misma de
    // otros planes de la carrera.
    public function motivoNoPuedeRecursar(Persona $alumno, int $idAnioLectivo, ?int $excluirHistorial = null): ?string
    {
        $anio = AnioLectivo::find($idAnioLectivo)?->anio;
        $historial = $alumno->historialAlumno()->with('condicion', 'anioLectivo')
            ->whereIn('id_materia', $this->idsEquivalentes())
            ->when($excluirHistorial, fn ($q, $id) => $q->whereKeyNot($id))
            ->get();
        $condicion = fn ($h) => $h->condicion?->nombre_condicion;

        // 1. Ya aprobada (en este plan o en uno anterior): no se recursa.
        if ($historial->contains(fn ($h) => CondicionAlumno::esAprobada($condicion($h)))) {
            return 'Ya la tiene aprobada, no puede recursarla.';
        }

        // 2. Ya la está cursando ese mismo año: evita la doble inscripción.
        if ($historial->contains(fn ($h) => $h->anioLectivo?->anio == $anio && in_array($condicion($h), CondicionAlumno::EN_CURSO, true))) {
            return "Ya la está cursando en {$anio}: no se puede inscribir dos veces.";
        }

        // 3. Tiene que haberla cursado antes: se mira la última cursada de un año previo.
        $ultima = $historial->filter(fn ($h) => $h->anioLectivo?->anio < $anio)->sortBy(fn ($h) => $h->anioLectivo->anio)->last();

        if (! $ultima) {
            return 'Para cargarla como Recursando tiene que tener una cursada anterior (de un año previo) de esta materia.';
        }

        // 4. Regular con la regularidad vigente: todavía puede rendir el final, no se recursa.
        if ($condicion($ultima) === 'Regular' && ! $ultima->regularidad_vencida) {
            $hasta = $ultima->fecha_limite_calculada?->format('d/m/Y');

            return 'Tiene la regularidad vigente' . ($hasta ? " (hasta el {$hasta})" : '') . ': todavía puede rendir el final, no puede recursarla.';
        }

        // 5. Motivo válido: quedó Libre, con Final Desaprobado o se le venció la regularidad.
        $motivoValido = in_array($condicion($ultima), ['Libre', CondicionAlumno::FINAL_DESAPROBADO], true) || $ultima->regularidad_vencida;

        return $motivoValido ? null
            : "La cursada anterior ({$ultima->anioLectivo->anio}) quedó \"{$condicion($ultima)}\": solo se recursa si quedó Libre, con Final Desaprobado o con la regularidad vencida.";
    }

    /**
     * Requisito de práctica: materias de los años ANTERIORES del mismo plan
     * que el alumno todavía no tiene aprobadas (final, promoción o
     * equivalencia; regular no alcanza). Cuenta lo aprobado en otro plan de
     * la carrera (misma materia del catálogo). Vacío si no aplica o cumple.
     */
    public function materiasPreviasSinAprobar(Persona $alumno): \Illuminate\Support\Collection
    {
        if (! $this->requiere_anios_previos_aprobados) {
            return collect();
        }

        $previas = self::with('nombreMateria')
            ->where('id_plan_estudio', $this->id_plan_estudio)
            ->where('id_anio_cursada', '<', $this->id_anio_cursada)
            ->where('activa', true)
            ->orderBy('id_anio_cursada')->orderBy('numero_orden')
            ->get();

        if ($previas->isEmpty()) {
            return collect();
        }

        $nombresAprobados = $alumno->historialAlumno()
            ->with('condicion', 'materia')
            ->whereHas('materia', fn ($q) => $q->where('id_carrera', $this->id_carrera))
            ->get()
            ->filter(fn ($h) => CondicionAlumno::esAprobada($h->condicion?->nombre_condicion))
            ->pluck('materia.id_nombre_materia')
            ->unique();

        return $previas->reject(fn (Materia $m) => $nombresAprobados->contains($m->id_nombre_materia))->values();
    }

    /** Fecha límite del requisito de práctica en un año dado (null si no tiene requisito). */
    public function fechaLimiteAprobacion(int $anio): ?\Illuminate\Support\Carbon
    {
        if (! $this->requiere_anios_previos_aprobados || ! $this->limite_aprobacion_mes || ! $this->limite_aprobacion_dia) {
            return null;
        }

        $mes = \Illuminate\Support\Carbon::create($anio, $this->limite_aprobacion_mes, 1);

        return $mes->day(min($this->limite_aprobacion_dia, $mes->daysInMonth))->endOfDay();
    }

    /** "31/07" para mostrar en pantalla. */
    public function getLimiteAprobacionTextoAttribute(): ?string
    {
        return $this->limite_aprobacion_mes && $this->limite_aprobacion_dia
            ? sprintf('%02d/%02d', $this->limite_aprobacion_dia, $this->limite_aprobacion_mes)
            : null;
    }

    /**
     * Estado del requisito de práctica para el alumno en el año lectivo activo:
     * null si no aplica o ya lo cumple; si no, ['vencido' => bool, 'fecha' => Carbon|null, 'faltan' => Collection].
     * Sin fecha límite cargada, se exige tenerlas aprobadas al inscribirse.
     */
    public function estadoRequisitoPractica(Persona $alumno): ?array
    {
        $faltan = $this->materiasPreviasSinAprobar($alumno);

        if ($faltan->isEmpty()) {
            return null;
        }

        $anio = AnioLectivo::activo()?->anio ?? (int) now()->year;
        $fecha = $this->fechaLimiteAprobacion((int) $anio);

        return [
            'vencido' => $fecha === null || now()->greaterThan($fecha),
            'fecha' => $fecha,
            'faltan' => $faltan,
        ];
    }

    /**
     * Aviso (no bloquea) para la práctica antes de la fecha límite: se puede
     * inscribir, pero si no aprueba lo que le falta a tiempo, la pierde.
     */
    public function avisoParaCursar(Persona $alumno): ?string
    {
        $estado = $this->estadoRequisitoPractica($alumno);

        if (! $estado || $estado['vencido']) {
            return null;
        }

        return 'Inscripción condicional: tiene que tener aprobadas hasta el ' . $estado['fecha']->format('d/m/Y')
            . ' todas las materias de años anteriores. Le falta: ' . self::listarNombres($estado['faltan']) . '.';
    }

    private static function listarNombres(\Illuminate\Support\Collection $materias): string
    {
        $nombres = $materias->map(fn (Materia $m) => $m->nombre)->filter();

        return $nombres->count() > 5
            ? $nombres->take(5)->implode(', ') . ' y ' . ($nombres->count() - 5) . ' más'
            : $nombres->implode(', ');
    }

    /**
     * Motivo por el que el alumno no puede inscribirse a cursar esta materia
     * todavía, o null si no tiene ningún bloqueo. Se usa tanto en el
     * autoservicio del alumno como en la pantalla de secretaría (ahí solo se
     * muestra como aviso, no impide la inscripción manual).
     */
    public function bloqueoParaCursar(Persona $alumno): ?string
    {
        if ($alumno->planCaducado($this->id_carrera)) {
            return 'Su plan de estudios caducó: secretaría tiene que pasarlo al plan vigente.';
        }

        if ($alumno->tieneCursadaCompleta($this->id_carrera)) {
            return 'Ya terminó de cursar la carrera (Cursada completa): solo puede rendir finales.';
        }

        // La matrícula se exige a todos, también en Primer Año: sin
        // matrícula paga no hay inscripción a materias.
        $anioLectivoActivo = AnioLectivo::activo();

        if ($anioLectivoActivo && ! $alumno->matriculaAlDia($anioLectivoActivo->id_anio_lectivo, $this->id_carrera)) {
            return "Tiene la matrícula {$anioLectivoActivo->anio} sin pagar.";
        }

        // En Primer Año no hay correlativas previas ni tiempo de haber
        // pagado cuotas o entregado papeles todavía — estos controles solo
        // tienen sentido a partir de 2do año, cuando el alumno ya viene
        // cursando y esas cosas ya deberían estar en regla.
        if ($this->anioCursada?->nombre_anio === 'Primer Año') {
            return null;
        }

        if ($requisito = $this->correlativaFaltanteParaCursar($alumno)) {
            return "Correlativa pendiente: {$requisito->nombre}";
        }

        // Práctica: todas las materias de años anteriores aprobadas a la fecha límite.
        if (($estado = $this->estadoRequisitoPractica($alumno)) && $estado['vencido']) {
            return ($estado['fecha']
                    ? 'Venció el plazo (' . $estado['fecha']->format('d/m/Y') . ') para tener aprobadas todas las materias de años anteriores'
                    : 'Tiene que tener aprobadas todas las materias de años anteriores')
                . '. Le falta: ' . self::listarNombres($estado['faltan']) . '.';
        }

        if ($alumno->superaLimiteDeuda($this->id_carrera)) {
            return 'Tiene ' . Persona::MESES_MAXIMOS_DEUDA_PARA_INSCRIBIRSE . ' cuotas o más sin pagar.';
        }

        $documentacionIncompleta = DocumentoRequisito::where('es_obligatorio', true)
            ->where(fn ($q) => $q->whereNull('id_carrera')->orWhere('id_carrera', $this->id_carrera))
            ->whereDoesntHave('controlDocumentacion', fn ($q) => $q->where('id_persona_alumno', $alumno->id_persona)
                ->whereHas('estadoDocumento', fn ($e) => $e->where('nombre_estado', 'Aprobado')))
            ->exists();

        if ($documentacionIncompleta) {
            return 'Tiene documentación obligatoria pendiente de entrega o aprobación.';
        }

        return null;
    }
}
