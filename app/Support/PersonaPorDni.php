<?php

namespace App\Support;

use App\Models\Persona;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Una persona = un DNI. Si alguien cumple más de una función (por ejemplo,
 * es docente y además secretaria), cada alta nueva reutiliza la persona que
 * ya existe en vez de intentar crear otra con el mismo DNI (que la base
 * rechaza). Para no mezclar a dos personas por un DNI mal tipeado, se
 * reutiliza solo si el apellido coincide con el ya cargado.
 */
class PersonaPorDni
{
    /**
     * La persona ya cargada con ese DNI, o null si el DNI es nuevo.
     *
     * @throws ValidationException si el DNI existe pero a nombre de otra persona.
     */
    public static function existente(string $dni, string $apellido, string $campo = 'dni'): ?Persona
    {
        $persona = Persona::where('dni', $dni)->first();

        if (! $persona) {
            return null;
        }

        if (self::normalizar($persona->apellido) !== self::normalizar($apellido)) {
            throw ValidationException::withMessages([
                $campo => "El DNI {$dni} ya está cargado a nombre de {$persona->apellido}, {$persona->nombre}. Revisá el DNI o el apellido.",
            ]);
        }

        return $persona;
    }

    /** Qué funciones cumple hoy la persona, para mostrarlo en los mensajes. */
    public static function funciones(Persona $persona): array
    {
        $funciones = [];

        if ($persona->usuario?->rol) {
            $funciones[] = $persona->usuario->rol->nombre_rol;
        }

        if ($persona->profesor) {
            $funciones[] = 'Docente';
        }

        return $funciones;
    }

    private static function normalizar(?string $texto): string
    {
        return mb_strtolower(preg_replace('/\s+/', ' ', trim(Str::ascii((string) $texto))));
    }
}
