<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class MesaExamen extends Model
{
    protected $table = 'mesa_examen';
    protected $primaryKey = 'id_mesa';

    protected $fillable = [
        'id_materia',
        'id_anio_lectivo',
        'id_turno',
        'id_llamado',
        'fecha_examen',
        'fecha_inicio_inscripcion',
        'fecha_fin_inscripcion',
        'id_estado_mesa',
        'cupo_maximo',
        'extraordinaria',
    ];

    protected $casts = [
        'fecha_examen' => 'date',
        'fecha_inicio_inscripcion' => 'date',
        'fecha_fin_inscripcion' => 'date',
        'extraordinaria' => 'boolean',
    ];

    public function materia(): BelongsTo
    {
        return $this->belongsTo(Materia::class, 'id_materia', 'id_materia');
    }

    public function anioLectivo(): BelongsTo
    {
        return $this->belongsTo(AnioLectivo::class, 'id_anio_lectivo', 'id_anio_lectivo');
    }

    public function turnoExamen(): BelongsTo
    {
        return $this->belongsTo(TurnoExamen::class, 'id_turno', 'id_turno');
    }

    public function llamadoExamen(): BelongsTo
    {
        return $this->belongsTo(LlamadoExamen::class, 'id_llamado', 'id_llamado');
    }

    public function estadoMesa(): BelongsTo
    {
        return $this->belongsTo(EstadoMesa::class, 'id_estado_mesa', 'id_estado_mesa');
    }

    public function inscripciones(): HasMany
    {
        return $this->hasMany(InscripcionMesa::class, 'id_mesa', 'id_mesa');
    }

    public function tribunal(): HasMany
    {
        return $this->hasMany(TribunalMesa::class, 'id_mesa', 'id_mesa');
    }

    public function acta(): HasOne
    {
        return $this->hasOne(Acta::class, 'id_mesa', 'id_mesa')->where('condicion', InscripcionMesa::REGULAR);
    }

    /**
     * Motivo por el que hoy no se puede inscribir a la mesa por fechas, o
     * null si el período está abierto (del inicio al fin, ambos inclusive:
     * con período del 1 al 7, se anota del 1 al 7).
     */
    public function motivoFueraDePeriodo(): ?string
    {
        $desde = $this->fecha_inicio_inscripcion;
        $hasta = $this->fecha_fin_inscripcion;

        if ($desde && today()->lt($desde)) {
            return 'La inscripción abre el ' . \App\Support\FechaEsp::corta($desde) . ($hasta ? ' y cierra el ' . \App\Support\FechaEsp::corta($hasta) : '') . '.';
        }

        if ($hasta && today()->gt($hasta)) {
            return 'La inscripción cerró el ' . \App\Support\FechaEsp::corta($hasta) . '. Consultá con secretaría.';
        }

        return null;
    }

    /**
     * El alumno puede darse de baja solo mientras dure el período de
     * inscripción, con el último día incluido (del 1 al 7: hasta el 7 a las
     * 23:59). Desde el día siguiente la baja la hace la institución.
     */
    public function permiteBajaDelAlumno(): bool
    {
        return $this->fecha_fin_inscripcion !== null
            && today()->lte($this->fecha_fin_inscripcion)
            && $this->estadoMesa?->nombre_estado === 'Programada';
    }

    /** Todas las actas de la mesa: la de regulares y, si hubo, la de libres. */
    public function actas(): HasMany
    {
        return $this->hasMany(Acta::class, 'id_mesa', 'id_mesa');
    }
}
