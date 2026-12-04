<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * - id_movimiento_caja: vincula el pago con el Egreso que generó en el
 *   Libro de Caja (null si el pago no quedó en estado "Pagado").
 *
 * No hay restricción única de (id_profesor, periodo) a nivel de base: en
 * producción ya existían pagos dobles reales a un mismo docente en el mismo
 * mes (montos distintos, no duplicados por error) antes de que se pensara
 * esta regla. La regla de "un sueldo por mes" ya se valida en
 * PagoDocenteController::store() a nivel de aplicación.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pago_docente', function (Blueprint $table) {
            $table->foreignId('id_movimiento_caja')->nullable()->after('observaciones')
                ->constrained('movimiento_caja', 'id_movimiento')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('pago_docente', function (Blueprint $table) {
            $table->dropConstrainedForeignId('id_movimiento_caja');
        });
    }
};
