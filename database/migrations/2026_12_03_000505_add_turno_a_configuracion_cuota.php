<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Turno opcional en la configuración de cuotas: una carrera puede tener un
 * precio general (sin turno) y, además, un precio distinto para un turno
 * puntual (ej. Tarde $130.000 cuando el resto paga $100.000). Si un alumno
 * cursa en un turno sin configuración propia, se le sigue cobrando la
 * general — no hace falta cargar los tres turnos si no cambian de precio.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('configuracion_cuota', 'id_turno_cursada')) {
            Schema::table('configuracion_cuota', function (Blueprint $table) {
                $table->foreignId('id_turno_cursada')->nullable()->after('id_carrera')
                    ->constrained('turno_cursada', 'id_turno_cursada');
            });
        }

        Schema::table('configuracion_cuota', function (Blueprint $table) {
            // La nueva índice cubre lo mismo que la vieja (empieza igual, por id_anio_lectivo),
            // así que se puede crear ANTES de borrar la vieja sin romper su llave foránea.
            $table->unique(['id_anio_lectivo', 'id_carrera', 'id_turno_cursada'], 'configuracion_cuota_turno_unica');
            // La vieja (año+carrera) solo dejaba una fila por carrera: ahora puede haber
            // una general (turno null) más una por cada turno con precio propio.
            $table->dropUnique('configuracion_cuota_anio_carrera_unique');
        });
    }

    public function down(): void
    {
        Schema::table('configuracion_cuota', function (Blueprint $table) {
            $table->unique(['id_anio_lectivo', 'id_carrera'], 'configuracion_cuota_anio_carrera_unique');
            $table->dropUnique('configuracion_cuota_turno_unica');
            $table->dropConstrainedForeignId('id_turno_cursada');
        });
    }
};
