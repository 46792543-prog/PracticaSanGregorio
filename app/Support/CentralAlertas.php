<?php

namespace App\Support;

use App\Models\AnioLectivo;
use App\Models\CondicionAlumno;
use App\Models\CuotaAlumno;
use App\Models\HistorialAlumno;
use App\Models\InscripcionCarrera;
use App\Models\Profesor;
use Illuminate\Support\Collection;

/**
 * Federa reglas de negocio ya existentes (cuotas vencidas, bajas recientes)
 * en una única lista de alertas activas para mostrar en el panel y el menú.
 */
class CentralAlertas
{
    private const DIAS_BAJA_RECIENTE = 7;

    /**
     * @param  bool  $paraDirector  Si es true, los enlaces de cada alerta apuntan a las
     *                              pantallas del Panel de Dirección; si es false, a sus
     *                              equivalentes accesibles desde el Panel de Secretaría.
     */
    public static function activas(bool $paraDirector = true): Collection
    {
        return collect()
            ->merge(self::alumnosConCuotasVencidas($paraDirector))
            ->merge(self::bajasAlumnoRecientes($paraDirector))
            ->merge(self::bajasProfesorRecientes($paraDirector))
            ->merge(self::practicasSinRequisito($paraDirector))
            ->sortByDesc('fecha')
            ->values();
    }

    public static function cantidad(bool $paraDirector = true): int
    {
        return self::activas($paraDirector)->count();
    }

    private static function alumnosConCuotasVencidas(bool $paraDirector): Collection
    {
        return CuotaAlumno::where('pagado', false)
            ->whereNotNull('fecha_vencimiento')
            ->where('fecha_vencimiento', '<', now())
            ->with('personaAlumno')
            ->get()
            ->groupBy('id_persona_alumno')
            ->map(function (Collection $cuotas) use ($paraDirector) {
                $alumno = $cuotas->first()->personaAlumno;
                $monto = $cuotas->sum(fn (CuotaAlumno $c) => $c->montoTotal());
                $masAntigua = $cuotas->min('fecha_vencimiento');

                return [
                    'tipo' => 'cuota_vencida',
                    'id_persona' => $alumno->id_persona, // para preparar el correo manual
                    'dni' => (string) $alumno->dni,       // para buscar por DNI
                    'severidad' => 'alta',
                    'titulo' => "Cuotas vencidas — {$alumno->apellido}, {$alumno->nombre}",
                    'descripcion' => $cuotas->count() . ' cuota(s) vencida(s), $' . number_format($monto, 0, ',', '.') . ' adeudado — vencida desde el ' . FechaEsp::corta($masAntigua),
                    'fecha' => $masAntigua,
                    'ruta' => $paraDirector
                        ? route('director.pagos.index', ['q' => $alumno->apellido])
                        : route('admin.alumnos.show', $alumno),
                ];
            })
            ->values();
    }

    private static function bajasAlumnoRecientes(bool $paraDirector): Collection
    {
        return InscripcionCarrera::whereNotNull('fecha_baja')
            ->where('fecha_baja', '>=', now()->subDays(self::DIAS_BAJA_RECIENTE))
            ->with('personaAlumno', 'carrera')
            ->get()
            ->map(fn (InscripcionCarrera $i) => [
                'tipo' => 'baja_alumno',
                'severidad' => 'media',
                'titulo' => "Baja de alumno — {$i->personaAlumno->apellido}, {$i->personaAlumno->nombre}",
                'dni' => (string) $i->personaAlumno->dni,
                'descripcion' => "Dado de baja de {$i->carrera->nombre_carrera} el " . FechaEsp::corta($i->fecha_baja),
                'fecha' => $i->fecha_baja,
                'ruta' => $paraDirector
                    ? route('director.auditoria.index', ['tipo' => 'baja_alumno'])
                    : route('admin.alumnos.show', $i->personaAlumno),
            ]);
    }

    private static function bajasProfesorRecientes(bool $paraDirector): Collection
    {
        return Profesor::whereNotNull('fecha_baja')
            ->where('fecha_baja', '>=', now()->subDays(self::DIAS_BAJA_RECIENTE))
            ->with('persona')
            ->get()
            ->map(fn (Profesor $p) => [
                'tipo' => 'baja_profesor',
                'severidad' => 'media',
                'titulo' => "Baja de profesor — {$p->persona->apellido}, {$p->persona->nombre}",
                'dni' => (string) $p->persona->dni,
                'descripcion' => 'Dado de baja el ' . FechaEsp::corta($p->fecha_baja),
                'fecha' => $p->fecha_baja,
                'ruta' => $paraDirector
                    ? route('director.auditoria.index', ['tipo' => 'baja_profesor'])
                    : route('admin.profesores.index'),
            ]);
    }

    /**
     * Pasada la fecha límite de una práctica (materia con "años anteriores
     * aprobados"), alumnos que la siguen cursando este año sin tener todo
     * aprobado: pierden la práctica y tienen que recursarla.
     */
    private static function practicasSinRequisito(bool $paraDirector): Collection
    {
        $anioLectivo = AnioLectivo::activo();

        if (! $anioLectivo) {
            return collect();
        }

        return HistorialAlumno::where('id_anio_lectivo', $anioLectivo->id_anio_lectivo)
            ->whereHas('condicion', fn ($q) => $q->whereIn('nombre_condicion', CondicionAlumno::EN_CURSO))
            ->whereHas('materia', fn ($q) => $q->where('requiere_anios_previos_aprobados', true))
            ->with('materia.nombreMateria', 'personaAlumno')
            ->get()
            ->map(function (HistorialAlumno $h) use ($anioLectivo, $paraDirector) {
                $fecha = $h->materia->fechaLimiteAprobacion((int) $anioLectivo->anio);

                if (! $h->personaAlumno || ($fecha && now()->lessThanOrEqualTo($fecha))) {
                    return null;
                }

                $faltan = $h->materia->materiasPreviasSinAprobar($h->personaAlumno);

                if ($faltan->isEmpty()) {
                    return null;
                }

                $alumno = $h->personaAlumno;

                return [
                    'tipo' => 'practica_sin_requisito',
                    'severidad' => 'alta',
                    'titulo' => "Práctica sin requisito — {$alumno->apellido}, {$alumno->nombre}",
                    'dni' => (string) $alumno->dni,
                    'descripcion' => "Cursa {$h->materia->nombre} pero al " . ($fecha ? FechaEsp::corta($fecha) : 'inscribirse')
                        . ' no tenía aprobadas: ' . $faltan->map(fn ($m) => $m->nombre)->take(5)->implode(', ')
                        . ($faltan->count() > 5 ? ' y ' . ($faltan->count() - 5) . ' más' : '') . '. Tiene que recursar la práctica.',
                    'fecha' => $fecha ?? now(),
                    'ruta' => $paraDirector
                        ? route('director.alertas.index', ['tipo' => 'practica_sin_requisito'])
                        : route('admin.alumnos.show', $alumno),
                ];
            })
            ->filter()
            ->values();
    }
}
