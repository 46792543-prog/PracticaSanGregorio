<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * nota_escrito pasa de decimal a texto corto para poder guardar "A"
     * (ausente a la parte escrita, pero rindió la oral) además del número
     * 0-10 de siempre. Sin doctrine/dbal en el proyecto, el cambio de tipo
     * de columna se hace con SQL crudo en vez de Blueprint::change().
     */
    public function up(): void
    {
        $driver = Schema::getConnection()->getDriverName();

        if ($driver === 'sqlite') {
            // SQLite no tipa de verdad las columnas: no hace falta ALTER.
            return;
        }

        DB::statement('ALTER TABLE detalle_acta MODIFY nota_escrito VARCHAR(10) NULL');
    }

    public function down(): void
    {
        $driver = Schema::getConnection()->getDriverName();

        if ($driver === 'sqlite') {
            return;
        }

        DB::statement("UPDATE detalle_acta SET nota_escrito = NULL WHERE nota_escrito NOT REGEXP '^[0-9]+(\\.[0-9]+)?$'");
        DB::statement('ALTER TABLE detalle_acta MODIFY nota_escrito DECIMAL(4,2) NULL');
    }
};
