<?php

namespace App\Exports;

use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;

/**
 * En los Excel exportados, todo texto se guarda como texto. Sin esto, una
 * descripción escrita como "=HYPERLINK(...)" o "=cmd|..." se convertía en
 * fórmula y se ejecutaba al abrir el archivo (inyección de fórmulas). Los
 * números siguen siendo números, así que las sumas en Excel funcionan igual.
 */
class TextoSinFormulas extends DefaultValueBinder
{
    public function bindValue(Cell $cell, mixed $value): bool
    {
        if (is_string($value)) {
            $cell->setValueExplicit($value, DataType::TYPE_STRING);

            return true;
        }

        return parent::bindValue($cell, $value);
    }
}
