<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * La institución paga a cada docente por materia (monto fijo configurado en
 * la materia, ver precio_mensual), no por hora cátedra ni por asistencia.
 * Se sacan del todo: la grilla de Horarios, las Inasistencias/licencias
 * docentes (ambas dependían de las horas cátedra por designación) y el
 * valor de la hora cátedra. La designación en sí (profesor + materia +
 * tipo + fechas) se mantiene, solo sin turno/horas/aula.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('horario_celda');
        Schema::dropIfExists('horario_asignacion');
        Schema::dropIfExists('horario_modulo');
        Schema::dropIfExists('inasistencia_docente');
        Schema::dropIfExists('licencia_docente');
        Schema::dropIfExists('tipo_licencia');
        Schema::dropIfExists('valor_hora_catedra');

        Schema::table('asignacion_profesor_materia', function (Blueprint $table) {
            $table->dropForeign(['id_anio_cursada']);
            $table->dropForeign(['id_turno_cursada']);
            $table->dropColumn(['horas_catedra', 'id_anio_cursada', 'id_turno_cursada', 'aula']);
        });

        Schema::table('configuracion_institucion', function (Blueprint $table) {
            $table->dropColumn('tope_valor_hora_catedra');
        });
    }

    public function down(): void
    {
        Schema::table('configuracion_institucion', function (Blueprint $table) {
            $table->decimal('tope_valor_hora_catedra', 10, 2)->nullable();
        });

        Schema::table('asignacion_profesor_materia', function (Blueprint $table) {
            $table->unsignedTinyInteger('horas_catedra')->nullable()->after('id_anio_lectivo');
            $table->foreignId('id_anio_cursada')->nullable()->constrained('anio_cursada', 'id_anio_cursada');
            $table->foreignId('id_turno_cursada')->nullable()->constrained('turno_cursada', 'id_turno_cursada');
            $table->string('aula', 20)->nullable();
        });

        Schema::create('valor_hora_catedra', function (Blueprint $table) {
            $table->id('id_valor_hora_catedra');
            $table->foreignId('id_carrera')->constrained('carrera', 'id_carrera');
            $table->enum('tipo', ['Titular', 'Interino', 'Suplente', 'Provisional']);
            $table->decimal('monto', 10, 2);
            $table->date('vigente_desde');
        });

        Schema::create('tipo_licencia', function (Blueprint $table) {
            $table->id('id_tipo_licencia');
            $table->string('nombre', 80)->unique();
            $table->string('articulo', 30)->nullable();
            $table->unsignedSmallInteger('tope_anual')->nullable();
            $table->unsignedSmallInteger('tope_mensual')->nullable();
            $table->boolean('con_goce')->default(true);
            $table->timestamps();
        });

        Schema::create('licencia_docente', function (Blueprint $table) {
            $table->id('id_licencia');
            $table->foreignId('id_profesor')->constrained('profesor', 'id_profesor');
            $table->foreignId('id_tipo_licencia')->constrained('tipo_licencia', 'id_tipo_licencia');
            $table->date('desde');
            $table->date('hasta');
            $table->string('documentacion', 20)->nullable();
            $table->date('fecha_presentacion')->nullable();
            $table->string('observaciones', 255)->nullable();
            $table->foreignId('id_persona_registra')->constrained('persona', 'id_persona');
            $table->timestamps();
        });

        Schema::create('horario_modulo', function (Blueprint $table) {
            $table->id('id_horario_modulo');
            $table->foreignId('id_carrera')->constrained('carrera', 'id_carrera');
            $table->foreignId('id_turno_cursada')->constrained('turno_cursada', 'id_turno_cursada');
            $table->unsignedTinyInteger('modulo');
            $table->time('hora_inicio');
            $table->time('hora_fin');
            $table->timestamps();
        });

        Schema::create('horario_asignacion', function (Blueprint $table) {
            $table->id('id_horario');
            $table->foreignId('id_asignacion')->constrained('asignacion_profesor_materia', 'id_asignacion');
            $table->foreignId('id_horario_modulo')->nullable()->constrained('horario_modulo', 'id_horario_modulo');
            $table->enum('dia_semana', ['Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes']);
            $table->time('hora_desde');
            $table->time('hora_fin');
        });

        Schema::create('horario_celda', function (Blueprint $table) {
            $table->id('id_horario_celda');
            $table->foreignId('id_horario_modulo')->constrained('horario_modulo', 'id_horario_modulo')->cascadeOnDelete();
            $table->enum('dia_semana', ['Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes']);
            $table->string('contenido', 150)->nullable();
            $table->timestamps();
            $table->unique(['id_horario_modulo', 'dia_semana']);
        });

        Schema::create('inasistencia_docente', function (Blueprint $table) {
            $table->id('id_inasistencia');
            $table->foreignId('id_licencia')->constrained('licencia_docente', 'id_licencia')->cascadeOnDelete();
            $table->foreignId('id_asignacion')->constrained('asignacion_profesor_materia', 'id_asignacion')->cascadeOnDelete();
            $table->date('fecha');
            $table->unsignedTinyInteger('horas_catedra');
        });
    }
};
