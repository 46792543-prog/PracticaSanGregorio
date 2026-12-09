<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InscripcionMesa extends Model
{
    protected $table = 'inscripcion_mesa';
    protected $primaryKey = 'id_inscripcion';

    public const REGULAR = 'regular';

    public const LIBRE = 'libre';

    /** Cuántas materias distintas de una carrera puede rendir un alumno en condición libre. */
    public const MAX_MATERIAS_LIBRES = 2;

    protected $fillable = [
        'id_mesa',
        'id_persona_alumno',
        'condicion',
        'fecha_inscripcion',
        'id_estado_inscripcion',
        'nota_examen',
        'resultado',
        'id_secretario_baja',
        'fecha_baja',
    ];

    protected $casts = [
        'fecha_inscripcion' => 'datetime',
        'fecha_baja' => 'datetime',
        'nota_examen' => 'decimal:2',
    ];

    /**
     * Materias distintas de la carrera que el alumno ya usó (o tiene pedidas)
     * para rendir libre. Las inscripciones rechazadas no cuentan.
     */
    public static function materiasLibresDe(Persona $alumno, int $idCarrera): \Illuminate\Support\Collection
    {
        return static::where('id_persona_alumno', $alumno->id_persona)
            ->where('condicion', self::LIBRE)
            ->whereHas('mesaExamen.materia', fn ($q) => $q->where('id_carrera', $idCarrera))
            ->whereDoesntHave('estadoInscripcion', fn ($q) => $q->where('nombre_estado', 'Rechazado'))
            ->with('mesaExamen')
            ->get()
            ->pluck('mesaExamen.id_materia')
            ->unique()
            ->values();
    }

    /**
     * Ordena alfabéticamente por apellido y después por nombre, sin que los
     * acentos ni las mayúsculas cambien el orden (lo pide el ministerio).
     */
    public static function ordenAlfabetico(\Illuminate\Support\Collection $inscripciones): \Illuminate\Support\Collection
    {
        $clave = fn (?string $texto) => mb_strtolower(\Illuminate\Support\Str::ascii(trim((string) $texto)));

        return $inscripciones
            ->sort(fn ($a, $b) => [$clave($a->personaAlumno?->apellido), $clave($a->personaAlumno?->nombre)]
                <=> [$clave($b->personaAlumno?->apellido), $clave($b->personaAlumno?->nombre)])
            ->values();
    }

    public function mesaExamen(): BelongsTo
    {
        return $this->belongsTo(MesaExamen::class, 'id_mesa', 'id_mesa');
    }

    public function personaAlumno(): BelongsTo
    {
        return $this->belongsTo(Persona::class, 'id_persona_alumno', 'id_persona');
    }

    public function estadoInscripcion(): BelongsTo
    {
        return $this->belongsTo(EstadoInscripcion::class, 'id_estado_inscripcion', 'id_estado_inscripcion');
    }

    public function secretarioBaja(): BelongsTo
    {
        return $this->belongsTo(Persona::class, 'id_secretario_baja', 'id_persona');
    }
}
