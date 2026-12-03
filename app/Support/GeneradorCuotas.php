<?php

namespace App\Support;

use App\Models\CondicionAlumno;
use App\Models\ConfiguracionCuota;
use App\Models\CuotaAlumno;
use App\Models\InscripcionCarrera;
use Illuminate\Support\Facades\DB;

/**
 * Genera la cuota de cada mes del período (mes_desde a mes_hasta) para los
 * alumnos activos de la carrera de la configuración. No duplica las que ya
 * existen. La usa Configuración de Cuotas.
 *
 *  - Regular y Recursante: mismo precio de Configuración de Cuotas (con sus aumentos).
 *  - Cursada completa: no se le genera (paga solo el mes en que rinde, a mano).
 * También se usa para un alumno solo (paraAlumno), así el que se inscribe
 * después de guardada la configuración igual tiene sus cuotas.
 */
class GeneradorCuotas
{
    // Las cuotas que le falten a un alumno en sus carreras activas (con configuración cargada). Nunca duplica.
    public static function paraAlumno(?int $idPersona): int
    {
        if (! $idPersona) {
            return 0;
        }

        return InscripcionCarrera::where('id_persona_alumno', $idPersona)
            ->whereHas('estadoInscripcion', fn ($q) => $q->where('nombre_estado', 'Activo'))
            ->get()
            ->sum(fn ($i) => ($config = ConfiguracionCuota::de($i->id_anio_lectivo, $i->id_carrera, $i->id_turno_cursada)) ? self::generar($config, $idPersona) : 0);
    }

    public static function generar(ConfiguracionCuota $configuracion, ?int $idPersona = null): int
    {
        $configuracion->loadMissing('anioLectivo', 'aumentos');
        $anio = $configuracion->anioLectivo;
        $creadas = 0;

        $inscripciones = InscripcionCarrera::with('condicion', 'personaAlumno')
            ->where('id_anio_lectivo', $anio->id_anio_lectivo)
            ->where('id_carrera', $configuracion->id_carrera)
            ->whereHas('estadoInscripcion', fn ($q) => $q->where('nombre_estado', 'Activo'))
            ->when($idPersona, fn ($q) => $q->where('id_persona_alumno', $idPersona))
            ->get();

        // Las cuotas que ya existen, en una sola consulta ("persona-mes"): así no se pregunta una por una.
        $existentes = CuotaAlumno::where('id_anio_lectivo', $anio->id_anio_lectivo)
            ->where('id_carrera', $configuracion->id_carrera)
            ->when($idPersona, fn ($q) => $q->where('id_persona_alumno', $idPersona))
            ->get(['id_persona_alumno', 'id_mes'])
            ->mapWithKeys(fn ($c) => ["{$c->id_persona_alumno}-{$c->id_mes}" => true]);
        $meses = range($configuracion->mes_desde, $configuracion->mes_hasta);

        // Solo a quien esta configuración (y no otra más específica de su turno) le corresponde.
        $inscripciones = $inscripciones->filter(fn ($i) => $configuracion->aplicaA($i));

        // A cada alumno solo le faltan los meses que no tiene; si no le falta ninguno, ni se lo mira.
        $inscripciones = $inscripciones->filter(fn ($i) => collect($meses)->contains(fn ($m) => ! isset($existentes["{$i->id_persona_alumno}-{$m}"])));

        DB::transaction(function () use ($inscripciones, $anio, $configuracion, $existentes, $meses, &$creadas) {
            foreach ($inscripciones as $inscripcion) {
                $condicion = $inscripcion->condicion?->nombre_condicion;

                if ($condicion === CondicionAlumno::CURSADA_COMPLETA) {
                    continue;
                }

                foreach ($meses as $mes) {
                    if (isset($existentes["{$inscripcion->id_persona_alumno}-{$mes}"])) {
                        continue; // ya la tiene: nunca se duplica
                    }

                    (new CuotaAlumno([
                        'id_persona_alumno' => $inscripcion->id_persona_alumno,
                        'id_anio_lectivo' => $anio->id_anio_lectivo,
                        'id_carrera' => $configuracion->id_carrera,
                        'id_mes' => $mes,
                    ]))->fill([
                        'concepto' => $configuracion->concepto,
                        'fecha_vencimiento' => ConfiguracionCuota::fechaVencimiento($anio->anio, $mes, $configuracion->dia_vencimiento),
                        'monto' => $configuracion->montoACobrar($mes),
                        'recargo' => 0,
                        'mora_aplicada' => false,
                        'pagado' => false,
                    ])->save();

                    $creadas++;
                }
            }
        });

        return $creadas;
    }
}
