<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Email real y bien escrito (usuarios, alumnos y docentes). Explica por qué no sirve:
 *  - sin espacios, con una sola @;
 *  - antes de la @: al menos 3 caracteres (letras, números, punto, guion, guion bajo o +);
 *  - después de la @: un dominio con terminación (ej: gmail.com), no "1@gmail";
 *  - detecta errores de tipeo comunes (gmial.com → gmail.com);
 *  - el dominio tiene que existir y recibir correo (consulta DNS).
 * Las mismas reglas (menos la del DNS) se revisan en pantalla mientras se escribe
 * (data-validar-email, ver partials/validacion-inputs).
 */
class EmailValido implements ValidationRule
{
    // Dominios conocidos: no hace falta consultar el DNS (más rápido y funciona sin internet).
    private const CONOCIDOS = ['gmail.com', 'hotmail.com', 'hotmail.com.ar', 'outlook.com', 'outlook.com.ar', 'yahoo.com', 'yahoo.com.ar', 'live.com', 'live.com.ar', 'icloud.com'];

    // Errores de tipeo frecuentes → cómo se escribe bien.
    private const TIPEOS = [
        'gmial.com' => 'gmail.com', 'gmai.com' => 'gmail.com', 'gmal.com' => 'gmail.com', 'gamil.com' => 'gmail.com',
        'gmail.co' => 'gmail.com', 'gmail.con' => 'gmail.com', 'gmail.cm' => 'gmail.com', 'gmail.om' => 'gmail.com', 'gmail.comm' => 'gmail.com',
        'hotmial.com' => 'hotmail.com', 'hotmal.com' => 'hotmail.com', 'hotmail.co' => 'hotmail.com', 'hotmail.con' => 'hotmail.com', 'hotamil.com' => 'hotmail.com',
        'outlok.com' => 'outlook.com', 'outlook.co' => 'outlook.com', 'outlook.con' => 'outlook.com',
        'yahooo.com' => 'yahoo.com', 'yaho.com' => 'yahoo.com', 'yahoo.con' => 'yahoo.com',
    ];

    private string $mensaje = 'El correo no es válido.';

    // Forma nueva de las reglas de validación (desde Laravel 10).
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! $this->passes($attribute, $value)) {
            $fail($this->mensaje);
        }
    }

    public function passes($attribute, $value): bool
    {
        $email = mb_strtolower(trim((string) $value));
        $error = self::error($email);

        if ($error === null) {
            $dominio = substr($email, strpos($email, '@') + 1);
            if (! in_array($dominio, self::CONOCIDOS, true) && ! checkdnsrr($dominio, 'MX') && ! checkdnsrr($dominio, 'A')) {
                $error = "El dominio \"{$dominio}\" no existe o no recibe correos. Revisá lo que escribiste después de la @.";
            }
        }

        $this->mensaje = $error ?? '';

        return $error === null;
    }

    // Por qué el correo no sirve (null si el formato está bien).
    public static function error(string $email): ?string
    {
        if ($email === '') {
            return 'Ingresá el correo.';
        }
        if (preg_match('/\s/', $email)) {
            return 'El correo no puede tener espacios.';
        }
        if (substr_count($email, '@') !== 1) {
            return substr_count($email, '@') === 0
                ? 'Al correo le falta la @ (ej: juan.perez@gmail.com).'
                : 'El correo tiene más de una @.';
        }

        [$usuario, $dominio] = explode('@', $email);

        if (mb_strlen($usuario) < 3) {
            return 'Antes de la @ tiene que haber al menos 3 caracteres (ej: juan.perez@gmail.com).';
        }
        if (! preg_match('/^[a-z0-9._+-]+$/', $usuario)) {
            return 'Antes de la @ solo se permiten letras sin tilde, números, punto, guion, guion bajo o +.';
        }
        if (str_starts_with($usuario, '.') || str_ends_with($usuario, '.') || str_contains($usuario, '..')) {
            return 'Antes de la @ el punto no puede ir al principio, al final ni dos seguidos.';
        }
        if ($dominio === '') {
            return 'Falta el dominio después de la @ (ej: @gmail.com).';
        }
        if (! str_contains($dominio, '.')) {
            return "Falta la terminación del dominio: \"@{$dominio}\" no está completo (ej: @{$dominio}.com).";
        }
        if (! preg_match('/^([a-z0-9]([a-z0-9-]*[a-z0-9])?\.)+[a-z]{2,}$/', $dominio)) {
            return 'El dominio después de la @ no es válido (ej: gmail.com, hotmail.com, instituto.edu.ar).';
        }
        if (isset(self::TIPEOS[$dominio])) {
            return "¿Quisiste decir @" . self::TIPEOS[$dominio] . "? \"@{$dominio}\" parece un error de tipeo.";
        }

        return null;
    }

    public function message(): string
    {
        return $this->mensaje;
    }
}
