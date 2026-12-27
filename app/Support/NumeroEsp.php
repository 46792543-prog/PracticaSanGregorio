<?php

namespace App\Support;

use NumberFormatter;

class NumeroEsp
{
    /**
     * Solo la palabra (para cuando el número va en su propia columna), ej:
     * "9.00" → "nueve". Siempre entera (se redondea), que es como se cargan
     * las notas en este colegio aunque la columna sea decimal. Null si no es
     * un número (ej: nota_escrito = "A" de ausente).
     */
    public static function letras(mixed $valor): ?string
    {
        if ($valor === null || $valor === '' || ! is_numeric($valor)) {
            return null;
        }

        return (new NumberFormatter('es', NumberFormatter::SPELLOUT))->format((int) round((float) $valor));
    }
}
