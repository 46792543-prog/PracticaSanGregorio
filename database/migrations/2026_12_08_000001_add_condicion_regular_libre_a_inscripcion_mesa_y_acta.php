<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Actas separadas para alumnos regulares y libres: cada inscripción a mesa
 * guarda en qué condición rinde el alumno, y una mesa puede tener hasta dos
 * actas (una regular y una libre) en vez de una sola.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inscripcion_mesa', function (Blueprint $table) {
            $table->string('condicion', 10)->default('regular')->after('id_persona_alumno');
        });

        Schema::table('acta', function (Blueprint $table) {
            $table->string('condicion', 10)->default('regular')->after('id_mesa');
        });

        // La FK usa el índice único de id_mesa: hay que soltarla para poder
        // cambiar ese índice por uno compuesto (id_mesa, condicion).
        Schema::table('acta', function (Blueprint $table) {
            $table->dropForeign(['id_mesa']);
            $table->dropUnique(['id_mesa']);
            $table->unique(['id_mesa', 'condicion'], 'uq_acta_mesa_condicion');
            $table->foreign('id_mesa')->references('id_mesa')->on('mesa_examen');
        });
    }

    public function down(): void
    {
        Schema::table('acta', function (Blueprint $table) {
            $table->dropForeign(['id_mesa']);
            $table->dropUnique('uq_acta_mesa_condicion');
        });

        \Illuminate\Support\Facades\DB::table('acta')->where('condicion', 'libre')->get()->each(function ($acta) {
            \Illuminate\Support\Facades\DB::table('detalle_acta')->where('id_acta', $acta->id_acta)->delete();
            \Illuminate\Support\Facades\DB::table('acta')->where('id_acta', $acta->id_acta)->delete();
        });

        Schema::table('acta', function (Blueprint $table) {
            $table->dropColumn('condicion');
            $table->unique('id_mesa');
            $table->foreign('id_mesa')->references('id_mesa')->on('mesa_examen');
        });

        Schema::table('inscripcion_mesa', function (Blueprint $table) {
            $table->dropColumn('condicion');
        });
    }
};
