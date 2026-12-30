<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Libro y folio donde quedó asentada cada materia del historial académico
 * (acta de examen, promoción, equivalencia o rectificación).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('historial_alumno', function (Blueprint $table) {
            $table->string('libro', 20)->nullable()->after('resolucion_equivalencia');
            $table->string('folio', 20)->nullable()->after('libro');
        });
    }

    public function down(): void
    {
        Schema::table('historial_alumno', function (Blueprint $table) {
            $table->dropColumn(['libro', 'folio']);
        });
    }
};
