<?php

namespace App\Support;

use App\Models\AsignacionProfesorMateria;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Cuánto se le paga a un docente en un mes: la suma del precio mensual
 * configurado (en Liquidación por materia) de cada materia que tiene designada
 * y vigente ese mes. No se paga por hora cátedra ni se descuenta por
 * inasistencias — es un monto fijo por materia dictada.
 *
 * La usan "Liquidación por materia" y "Pago de docentes" (el monto sale de acá).
 */
class LiquidacionDocente
{
    // Liquidación de un docente en un mes.
    public static function calcular(int $idProfesor, Carbon $periodo): array
    {
        $detalle = self::designacionesDelMes($periodo)
            ->where('id_profesor', $idProfesor)
            ->map(fn (AsignacionProfesorMateria $d) => [
                'materia' => $d->materia->nombre,
                'carrera' => $d->materia->carrera?->nombre_carrera,
                'tipo' => $d->tipo,
                'precio' => $d->materia->precio_mensual !== null ? (float) $d->materia->precio_mensual : null,
            ])->values();

        return [
            'detalle' => $detalle,
            'total' => round((float) $detalle->sum('precio'), 2),
            // Materias sin precio cargado (no se puede liquidar hasta cargarlo).
            'materias_sin_precio' => $detalle->whereNull('precio')->pluck('materia')->unique()->values(),
        ];
    }

    // Liquidación de todos los docentes con designaciones en el mes.
    public static function delMes(Carbon $periodo): Collection
    {
        return self::designacionesDelMes($periodo)
            ->groupBy('id_profesor')
            ->map(fn ($desig, $idProfesor) => ['profesor' => $desig->first()->profesor] + self::calcular((int) $idProfesor, $periodo))
            ->sortBy(fn ($fila) => $fila['profesor']->apellido)
            ->values();
    }

    // Designaciones que estuvieron vigentes algún día del mes: dadas de alta antes de
    // que termine el mes, y sin baja o con baja después de que empezó.
    private static function designacionesDelMes(Carbon $periodo): Collection
    {
        $inicio = $periodo->copy()->startOfMonth();
        $fin = $periodo->copy()->endOfMonth();

        return AsignacionProfesorMateria::with('materia.nombreMateria', 'materia.carrera', 'profesor.persona')
            ->whereNotNull('fecha_alta')
            ->whereDate('fecha_alta', '<=', $fin)
            ->where(fn ($q) => $q->whereNull('fecha_baja')->orWhereDate('fecha_baja', '>=', $inicio))
            // Una finalizada sin fecha de baja no se cuenta.
            ->where(fn ($q) => $q->where('activa', true)->orWhereNotNull('fecha_baja'))
            ->get();
    }
}
