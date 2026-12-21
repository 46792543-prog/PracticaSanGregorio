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
}
