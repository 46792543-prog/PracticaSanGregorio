<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Se saca la tarifa especial por cantidad de materias para recursantes: de
 * ahora en más un recursante paga lo mismo que un alumno regular (el precio
 * vigente de Configuración de Cuotas), sin tabla aparte.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('tarifa_recursante');
    }

    public function down(): void
    {
        Schema::create('tarifa_recursante', function (Blueprint $table) {
            $table->id('id_tarifa_recursante');
            $table->foreignId('id_anio_lectivo')->constrained('anio_lectivo', 'id_anio_lectivo');
            $table->foreignId('id_carrera')->constrained('carrera', 'id_carrera');
            $table->unsignedTinyInteger('cantidad_materias');
            $table->decimal('monto', 10, 2);
            $table->timestamps();

            $table->unique(['id_anio_lectivo', 'id_carrera', 'cantidad_materias'], 'tarifa_recursante_unica');
        });
    }
};
