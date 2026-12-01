<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Requisito de las prácticas: para cursarla, el alumno tiene que tener
 * APROBADAS (final, promoción o equivalencia; no alcanza con regular) todas
 * las materias de los años anteriores del plan. Puede inscribirse igual a
 * principio de año, pero si a la fecha límite (día/mes, configurable por
 * materia: ej. 31/07) todavía le falta alguna, pierde la práctica y tiene
 * que recursarla.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('materia', function (Blueprint $table) {
            $table->boolean('requiere_anios_previos_aprobados')->default(false)->after('es_taller');
            $table->unsignedTinyInteger('limite_aprobacion_dia')->nullable()->after('requiere_anios_previos_aprobados');
            $table->unsignedTinyInteger('limite_aprobacion_mes')->nullable()->after('limite_aprobacion_dia');
        });
    }

    public function down(): void
    {
        Schema::table('materia', function (Blueprint $table) {
            $table->dropColumn(['requiere_anios_previos_aprobados', 'limite_aprobacion_dia', 'limite_aprobacion_mes']);
        });
    }
};
