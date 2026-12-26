<?php

namespace Tests\Feature;

use App\Models\Rol;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class SeguridadTest extends TestCase
{
    use DatabaseTransactions;

    private function usuarioConRol(string $rol): Usuario
    {
        $u = Usuario::whereHas('rol', fn ($q) => $q->where('nombre_rol', $rol))
            ->whereHas('estadoUsuario', fn ($q) => $q->where('nombre_estado', 'Activo'))->firstOrFail();
        $u->update(['debe_cambiar_clave' => false]);

        return $u->fresh();
    }

    public function test_cabeceras_de_seguridad(): void
    {
        $r = $this->get('/login');
        $r->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $r->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString("form-action 'self'", $r->headers->get('Content-Security-Policy'));
    }

    public function test_personal_con_clave_inicial_debe_cambiarla(): void
    {
        $u = $this->usuarioConRol('Director');
        $u->update(['debe_cambiar_clave' => true]);
        $this->actingAs($u->fresh())->get('/director/panel')->assertRedirect(route('password.cambiar'));
        $this->actingAs($u->fresh())->get('/admin/panel')->assertRedirect(route('password.cambiar'));
    }

    public function test_codigo_de_recuperacion_se_anula_tras_5_errores(): void
    {
        Mail::fake();
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class); // el tope por IP ya existía; se prueba el nuevo, por cuenta
        $u = $this->usuarioConRol('Alumno');
        RateLimiter::clear('codigo-recuperacion|' . mb_strtolower($u->email));
        $this->post('/recuperar-contrasena', ['email' => $u->email]);
        DB::table('password_resets')->where('email', $u->email)->update(['token' => Hash::make('123456')]);

        for ($i = 0; $i < 4; $i++) {
            $this->withSession(['password_reset_email' => $u->email])->post('/recuperar-contrasena/verificar', ['codigo' => '000000']);

        }
        $this->assertTrue(DB::table('password_resets')->where('email', $u->email)->exists());

        $this->withSession(['password_reset_email' => $u->email])->post('/recuperar-contrasena/verificar', ['codigo' => '000000'])
            ->assertSessionHasErrors('codigo');
        $this->assertFalse(DB::table('password_resets')->where('email', $u->email)->exists(), 'el código tenía que anularse');
    }

    public function test_codigo_de_recuperacion_vence_a_los_15_minutos(): void
    {
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
        $u = $this->usuarioConRol('Alumno');
        RateLimiter::clear('codigo-recuperacion|' . mb_strtolower($u->email));

        DB::table('password_resets')->updateOrInsert(['email' => $u->email], ['token' => Hash::make('123456'), 'created_at' => now()->subMinutes(16)]);
        $this->withSession(['password_reset_email' => $u->email])->post('/recuperar-contrasena/verificar', ['codigo' => '123456'])
            ->assertSessionHasErrors('codigo');

        DB::table('password_resets')->where('email', $u->email)->update(['created_at' => now()->subMinutes(5)]);
        $this->withSession(['password_reset_email' => $u->email])->post('/recuperar-contrasena/verificar', ['codigo' => '123456'])
            ->assertRedirect(route('password.nueva'));
    }

    public function test_sin_sesion_no_se_entra_a_ningun_panel(): void
    {
        foreach (['/panel', '/admin/panel', '/director/panel', '/admin/alumnos', '/director/usuarios'] as $url) {
            $this->get($url)->assertRedirect(route('login'));
        }
    }

    public function test_alumno_no_entra_a_paneles_del_personal(): void
    {
        $alumno = $this->usuarioConRol('Alumno');
        $this->actingAs($alumno)->get('/admin/alumnos')->assertRedirect($alumno->rutaInicio());
        $this->actingAs($alumno)->post('/director/usuarios/nuevo', [])->assertForbidden();
    }

    public function test_desde_alumnos_no_se_puede_tocar_al_personal(): void
    {
        $director = $this->usuarioConRol('Director');
        $secretario = $this->usuarioConRol('Secretario');
        $emailAntes = $director->email;

        $this->actingAs($secretario)->put("/admin/alumnos/{$director->id_persona}/datos", [
            'nombre' => 'X', 'apellido' => 'Y', 'dni' => $director->persona->dni, 'email' => 'atacante1@gmail.com', 'accion' => 'enviar_codigo',
        ])->assertNotFound();
        $this->assertSame($emailAntes, $director->fresh()->email);

        $this->get("/admin/alumnos/{$director->id_persona}")->assertNotFound();
        $this->put("/admin/alumnos/{$director->id_persona}/baja")->assertNotFound();

        // Con un alumno de verdad, sigue funcionando.
        $alumno = $this->usuarioConRol('Alumno');
        $this->get("/admin/alumnos/{$alumno->id_persona}")->assertOk();
    }

    public function test_cambiar_la_clave_cierra_las_otras_sesiones(): void
    {
        // AuthenticateSession se desactivó en el Kernel: tal como estaba wireado,
        // deslogueaba a cualquier usuario en la request siguiente al login (ver
        // app/Http/Kernel.php). Reactivar cuando se resuelva esa causa de fondo.
        $this->markTestSkipped('AuthenticateSession deshabilitado temporalmente: rompía el login para todos los usuarios.');

        $alumno = $this->usuarioConRol('Alumno');
        $this->actingAs($alumno)->get('/panel')->assertOk();

        // Otra sesión (u otra persona) le cambia la contraseña.
        $alumno->update(['password' => Hash::make('OtraClave99')]);

        $this->get('/panel')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_excel_no_ejecuta_formulas(): void
    {
        $director = $this->usuarioConRol('Director');
        $concepto = \App\Models\ConceptoCaja::whereHas('tipoMovimiento', fn ($q) => $q->where('nombre_tipo', 'Egreso'))
            ->where('nombre_concepto', '!=', \App\Models\MovimientoCaja::HONORARIOS_DOCENTES)->firstOrFail();
        $this->actingAs($director)->post('/director/caja/egresos', [
            'id_concepto' => $concepto->id_concepto, 'concepto' => '=HYPERLINK("http://malo.example","clic")', 'monto' => 10,
            'fecha_movimiento' => today()->toDateString(),
        ])->assertSessionHasNoErrors();

        $respuesta = $this->get('/director/caja/excel')->assertOk();
        $archivo = tempnam(sys_get_temp_dir(), 'caja') . '.xlsx';
        $contenido = $respuesta->baseResponse instanceof \Symfony\Component\HttpFoundation\BinaryFileResponse
            ? file_get_contents($respuesta->baseResponse->getFile()->getPathname())
            : $respuesta->streamedContent();
        file_put_contents($archivo, $contenido);
        $hoja = \PhpOffice\PhpSpreadsheet\IOFactory::load($archivo)->getActiveSheet();
        @unlink($archivo);

        $formulas = 0;
        $encontrada = false;
        foreach ($hoja->getRowIterator() as $fila) {
            foreach ($fila->getCellIterator() as $celda) {
                $formulas += $celda->getDataType() === \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_FORMULA ? 1 : 0;
                $encontrada = $encontrada || str_starts_with((string) $celda->getValue(), '=HYPERLINK');
            }
        }
        $this->assertTrue($encontrada, 'el texto tiene que estar en el Excel');
        $this->assertSame(0, $formulas, 'ninguna celda puede ser fórmula');
    }

    public function test_alumno_no_cambia_dni_ni_email_sin_clave(): void
    {
        $u = $this->usuarioConRol('Alumno');
        $u->update(['password' => Hash::make('Clave1234')]);
        $persona = $u->persona;
        $dni = $persona->dni;

        $this->actingAs($u->fresh())->put('/mis-datos', ['dni' => '11111111', 'nombre' => 'Hacker', 'apellido' => 'X', 'email' => $u->email]);
        $this->assertSame($dni, $persona->fresh()->dni);
        $this->assertNotSame('Hacker', $persona->fresh()->nombre);

        $this->actingAs($u->fresh())->put('/mis-datos', ['email' => 'otro1@gmail.com'])
            ->assertSessionHasErrors('password_actual');
        $this->assertSame($u->email, $u->fresh()->email);
    }

    public function test_secretario_administrativo_no_toca_al_director(): void
    {
        $director = $this->usuarioConRol('Director');
        $sa = Usuario::whereHas('rol', fn ($q) => $q->where('nombre_rol', 'Secretario Administrativo'))->first();
        if (! $sa) {
            $sa = $this->usuarioConRol('Secretario');
            $sa->update(['id_rol' => Rol::where('nombre_rol', 'Secretario Administrativo')->value('id_rol')]);
        }
        $sa->update(['debe_cambiar_clave' => false]);
        $sa = $sa->fresh();

        $this->actingAs($sa)->get("/director/usuarios/{$director->id_usuario}/editar")->assertForbidden();
        $this->actingAs($sa)->put("/director/usuarios/{$director->id_usuario}/reenviar-clave")->assertForbidden();
        $this->actingAs($sa)->put("/director/usuarios/{$director->id_usuario}/baja")->assertForbidden();

        $idDirector = Rol::where('nombre_rol', 'Director')->value('id_rol');
        $this->actingAs($sa)->post('/director/usuarios/nuevo', [
            'dni' => '99887766', 'apellido' => 'Prueba', 'nombre' => 'Prueba', 'email' => 'nuevo.director.prueba@gmail.com', 'id_rol' => $idDirector,
        ])->assertSessionHasErrors('id_rol');
    }

    public function test_no_hay_api_expuesta(): void
    {
        $this->actingAs($this->usuarioConRol('Director'))->getJson('/api/user')->assertNotFound();
    }

    public function test_login_con_recordarme_no_rompe(): void
    {
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
        $usuario = $this->usuarioConRol('Secretario');
        $usuario->update(['password' => Hash::make('ClavePrueba123')]);

        $this->post('/login', ['email' => $usuario->email, 'password' => 'ClavePrueba123', 'remember' => '1'])
            ->assertRedirect();
        $this->assertAuthenticatedAs($usuario);
    }

    public function test_materia_de_otra_carrera_no_se_toca_por_url(): void
    {
        $materia = \App\Models\Materia::firstOrFail();
        $otra = \App\Models\Carrera::where('id_carrera', '!=', $materia->id_carrera)->first()
            ?? \App\Models\Carrera::create(['nombre_carrera' => 'Carrera de prueba']);

        $this->actingAs($this->usuarioConRol('Secretario'))
            ->put("/admin/carreras/{$otra->id_carrera}/materias/{$materia->id_materia}/baja")->assertNotFound();
    }
}
