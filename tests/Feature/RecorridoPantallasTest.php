<?php

namespace Tests\Feature;

use App\Models\Usuario;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class RecorridoPantallasTest extends TestCase
{
    use DatabaseTransactions;

    // Primer id existente para cada parámetro de ruta (tabla y clave).
    private const PARAMETROS = [
        'persona' => ['inscripcion_carrera', 'id_persona_alumno'],
        'carrera' => ['carrera', 'id_carrera'],
        'mesa' => ['mesa_examen', 'id_mesa'],
        'profesor' => ['profesor', 'id_profesor'],
        'usuario' => ['usuario', 'id_usuario'],
        'controlDocumentacion' => ['control_documentacion', 'id_control'],
        'plan' => ['plan_estudio', 'id_plan_estudio'],
        'principal' => ['correlativa', 'id_materia_principal'],
    ];

    public function test_todas_las_pantallas_abren(): void
    {
        $errores = [];
        $probadas = 0;

        foreach (['Director', 'Secretario', 'Alumno'] as $nombreRol) {
            $usuario = Usuario::whereHas('rol', fn ($q) => $q->where('nombre_rol', $nombreRol))
                ->whereHas('estadoUsuario', fn ($q) => $q->where('nombre_estado', 'Activo'))->first();
            if (! $usuario) {
                continue;
            }
            $usuario->update(['debe_cambiar_clave' => false]);

            foreach (Route::getRoutes() as $ruta) {
                if (! in_array('GET', $ruta->methods(), true) || ! in_array('auth', $ruta->gatherMiddleware(), true)) {
                    continue;
                }

                $uri = $ruta->uri();
                $ok = true;
                $uri = preg_replace_callback('/\{(\w+)\??\}/', function ($m) use (&$ok) {
                    [$tabla, $columna] = self::PARAMETROS[$m[1]] ?? [null, null];
                    $valor = $tabla ? DB::table($tabla)->value($columna) : null;
                    $ok = $ok && $valor !== null;

                    return (string) $valor;
                }, $uri);

                if (! $ok || str_contains($uri, 'logout')) {
                    continue;
                }

                $probadas++;
                $respuesta = $this->actingAs($usuario->fresh())->get('/' . ltrim($uri, '/'));

                if ($respuesta->getStatusCode() >= 500) {
                    $mensaje = $respuesta->exception ? $respuesta->exception->getMessage() : 'error 500';
                    $errores[] = "[{$nombreRol}] /{$uri} → " . mb_substr($mensaje, 0, 220);
                }
            }
        }

        fwrite(STDERR, "\nPantallas probadas: {$probadas}\n");
        $this->assertSame([], $errores, implode("\n", $errores));
    }
}
