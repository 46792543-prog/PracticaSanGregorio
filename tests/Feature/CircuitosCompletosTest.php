<?php

namespace Tests\Feature;

use App\Models\Acta;
use App\Models\CondicionAlumno;
use App\Models\ConceptoCaja;
use App\Models\CuotaAlumno;
use App\Models\EstadoMesa;
use App\Models\HistorialAlumno;
use App\Models\InscripcionCarrera;
use App\Models\InscripcionMesa;
use App\Models\LlamadoExamen;
use App\Models\MatriculaAlumno;
use App\Models\Materia;
use App\Models\MesaExamen;
use App\Models\MovimientoCaja;
use App\Models\Persona;
use App\Models\TurnoExamen;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Circuitos completos que guardan datos, de punta a punta y como lo haría
 * cada usuario desde la pantalla. Todo corre dentro de una transacción que
 * se deshace al final: la base no queda modificada.
 */
class CircuitosCompletosTest extends TestCase
{
    use DatabaseTransactions;

    private function usuario(string $rol): Usuario
    {
        $u = Usuario::whereHas('rol', fn ($q) => $q->where('nombre_rol', $rol))
            ->whereHas('estadoUsuario', fn ($q) => $q->where('nombre_estado', 'Activo'))->firstOrFail();
        $u->update(['debe_cambiar_clave' => false]);

        return $u->fresh();
    }

    /** Da de alta un alumno nuevo por los 3 pasos de secretaría, copiando la situación académica de uno existente. */
    private function altaAlumno(): array
    {
        Mail::fake();
        $secretario = $this->usuario('Secretario');
        $modelo = InscripcionCarrera::whereHas('estadoInscripcion', fn ($q) => $q->where('nombre_estado', 'Activo'))
            ->latest('id_inscripcion_carrera')->firstOrFail();

        $dni = (string) random_int(40000000, 49999999);
        $this->actingAs($secretario)->post('/admin/alumnos/nuevo', [
            'dni' => $dni, 'apellido' => 'Zzprueba', 'nombre' => 'Circuito', 'email' => "circ{$dni}@gmail.com",
        ])->assertRedirect(route('admin.alumnos.academico'));

        $this->post('/admin/alumnos/nuevo/academico', [
            'carrera_id' => $modelo->id_carrera, 'anio_cursada_id' => $modelo->id_anio_cursada,
            'anio_lectivo_id' => $modelo->id_anio_lectivo, 'turno_cursada_id' => $modelo->id_turno_cursada,
        ])->assertRedirect(route('admin.alumnos.acceso'));

        $this->get('/admin/alumnos/nuevo/acceso')->assertOk();
        $this->post('/admin/alumnos/nuevo/confirmar')->assertSessionHasNoErrors();

        $persona = Persona::where('dni', $dni)->firstOrFail();
        $inscripcion = InscripcionCarrera::where('id_persona_alumno', $persona->id_persona)->firstOrFail();

        // Sin deudas que bloqueen: matrícula del año paga.
        MatriculaAlumno::updateOrCreate(
            ['id_persona_alumno' => $persona->id_persona, 'id_anio_lectivo' => $inscripcion->id_anio_lectivo, 'id_carrera' => $inscripcion->id_carrera],
            ['monto' => 1000, 'pagado' => true, 'fecha_pago' => now()]
        );

        // Cuotas del año pagas (si no, la regla de "3 cuotas impagas" lo frena, con razón).
        foreach (range(1, 12) as $mes) {
            $c = CuotaAlumno::firstOrNew([
                'id_persona_alumno' => $persona->id_persona, 'id_anio_lectivo' => $inscripcion->id_anio_lectivo,
                'id_carrera' => $inscripcion->id_carrera, 'id_mes' => $mes,
            ]);
            $c->fill(['monto' => 1000, 'recargo' => 0, 'pagado' => true, 'fecha_pago' => now(), 'fecha_vencimiento' => now()])->save();
        }

        $usuario = $persona->usuario;
        $usuario->update(['password' => Hash::make('Clave1234'), 'debe_cambiar_clave' => false]);

        return [$persona->fresh(), $usuario->fresh(), $inscripcion];
    }

    private function historial(Persona $p, Materia $m, int $idAnio, string $condicion): void
    {
        HistorialAlumno::create([
            'id_persona_alumno' => $p->id_persona, 'id_materia' => $m->id_materia, 'id_anio_lectivo' => $idAnio,
            'id_condicion' => CondicionAlumno::where('nombre_condicion', $condicion)->value('id_condicion'),
            'fecha_ultima_modificacion' => now(),
        ]);
    }

    /** Mesa con inscripción abierta hoy; el examen en febrero para no exigir cuota del mes anterior. */
    private function mesa(Materia $m, int $idAnio, bool $abierta = true): MesaExamen
    {
        return MesaExamen::create([
            'id_materia' => $m->id_materia, 'id_anio_lectivo' => $idAnio,
            'id_turno' => TurnoExamen::value('id_turno'), 'id_llamado' => LlamadoExamen::value('id_llamado'),
            'fecha_examen' => now()->addYear()->setDate(now()->year + 1, 2, 15),
            'fecha_inicio_inscripcion' => $abierta ? today()->subDay() : today()->subDays(10),
            'fecha_fin_inscripcion' => $abierta ? today()->addDays(2) : today()->subDays(3),
            'id_estado_mesa' => EstadoMesa::where('nombre_estado', 'Programada')->value('id_estado_mesa'),
        ]);
    }

    /** Materias del plan del alumno sin correlativas pendientes para él. */
    private function materiasLibresDeCorrelativas(Persona $p, InscripcionCarrera $insc, int $cuantas): array
    {
        $materias = Materia::where('id_carrera', $insc->id_carrera)->where('id_plan_estudio', $insc->id_plan_estudio)
            ->get()->filter(fn (Materia $m) => $m->correlativasFaltantes($p)->isEmpty())->values();

        $this->assertGreaterThanOrEqual($cuantas, $materias->count(), 'No hay suficientes materias sin correlativas para probar');

        return $materias->take($cuantas)->all();
    }

    public function test_login_real_y_cambio_de_clave_obligatorio(): void
    {
        [, $usuario] = $this->altaAlumno();
        auth()->logout();

        $this->post('/login', ['email' => $usuario->email, 'password' => 'mala1234'])->assertSessionHasErrors('email');
        $this->assertGuest();

        $usuario->update(['debe_cambiar_clave' => true]);
        $this->post('/login', ['email' => $usuario->email, 'password' => 'Clave1234'])->assertRedirect($usuario->rutaInicio());
        $this->assertAuthenticatedAs($usuario);
        $this->get('/panel')->assertRedirect(route('password.cambiar'));

        $this->put('/cambiar-clave', ['password_actual' => 'Clave1234', 'password' => 'Nueva5678', 'password_confirmation' => 'Nueva5678'])
            ->assertSessionHasNoErrors();
        $this->assertFalse($usuario->fresh()->debe_cambiar_clave);
        $this->get('/panel')->assertOk();
    }

    /** Un nombre de materia con comillas no puede inyectar JavaScript en el portal del alumno. */
    public function test_nombre_de_materia_no_inyecta_javascript(): void
    {
        [$persona, $usuario, $insc] = $this->altaAlumno();
        [$materia] = $this->materiasLibresDeCorrelativas($persona, $insc, 1);
        $this->historial($persona, $materia, $insc->id_anio_lectivo, 'Regular');
        $mesa = $this->mesa($materia, $insc->id_anio_lectivo);
        $materia->nombreMateria->update(['nombre' => "Prueba'); alert(1); //"]);

        $this->actingAs($usuario)->get('/mesas-examen?turno='.$mesa->id_turno)->assertOk()
            ->assertDontSee("abrirModalInscripcion('Prueba&#039;", false)
            ->assertSee('Prueba\u0027); alert(1);', false);
    }

    public function test_mesa_regular_inscripcion_baja_y_acta(): void
    {
        [$persona, $usuario, $insc] = $this->altaAlumno();
        [$materia] = $this->materiasLibresDeCorrelativas($persona, $insc, 1);
        $this->historial($persona, $materia, $insc->id_anio_lectivo, 'Regular');
        $mesa = $this->mesa($materia, $insc->id_anio_lectivo);

        // Se inscribe y se da de baja dentro del período.
        $this->actingAs($usuario)->post("/mesas-examen/{$mesa->id_mesa}/inscribirme")->assertSessionHasNoErrors();
        $inscripcion = InscripcionMesa::where('id_mesa', $mesa->id_mesa)->where('id_persona_alumno', $persona->id_persona)->firstOrFail();
        $this->assertSame('regular', $inscripcion->condicion);

        $this->delete("/mis-inscripciones/{$inscripcion->id_inscripcion}")->assertSessionHasNoErrors();
        $this->assertNull(InscripcionMesa::find($inscripcion->id_inscripcion));

        // Se vuelve a inscribir; cerrado el período ya no puede darse de baja.
        $this->post("/mesas-examen/{$mesa->id_mesa}/inscribirme")->assertSessionHasNoErrors();
        $inscripcion = InscripcionMesa::where('id_mesa', $mesa->id_mesa)->where('id_persona_alumno', $persona->id_persona)->firstOrFail();
        $mesa->update(['fecha_inicio_inscripcion' => today()->subDays(10), 'fecha_fin_inscripcion' => today()->subDay()]);
        $this->delete("/mis-inscripciones/{$inscripcion->id_inscripcion}")->assertSessionHasErrors('baja');
        $this->assertNotNull(InscripcionMesa::find($inscripcion->id_inscripcion));

        // Secretaría acepta y cierra el acta de regulares con un 8 aprobado.
        $secretario = $this->usuario('Secretario');
        $this->actingAs($secretario)->put("/admin/inscripciones/{$inscripcion->id_inscripcion}", ['estado' => 'Aceptado'])->assertSessionHasNoErrors();
        $this->post("/admin/actas/{$mesa->id_mesa}/cerrar", [
            'condicion' => 'regular', 'libro' => 'T1', 'folio' => 'F' . $mesa->id_mesa,
            'notas' => [$persona->id_persona => ['nota_escrito' => 8, 'nota_final' => 8, 'resultado' => 'aprobado']],
        ])->assertSessionHasNoErrors();

        $acta = Acta::where('id_mesa', $mesa->id_mesa)->where('condicion', 'regular')->firstOrFail();
        $this->assertSame('generada', $acta->estado);
        $this->assertSame('aprobado', $acta->detalles()->value('resultado'));
        $historialFinal = HistorialAlumno::where('id_persona_alumno', $persona->id_persona)->where('id_materia', $materia->id_materia)->first();
        $this->assertSame('Examen Final', $historialFinal->condicion->nombre_condicion);
        // El libro y folio del acta quedan como referencia en el historial.
        $this->assertSame('T1', $historialFinal->libro);
        $this->assertSame('F' . $mesa->id_mesa, $historialFinal->folio);

        // Con resultado en el acta cerrada, ya no se lo puede quitar.
        $this->delete("/admin/actas/{$mesa->id_mesa}/alumnos/{$inscripcion->id_inscripcion}")->assertSessionHasErrors();
        $this->get("/admin/mesas/{$mesa->id_mesa}/acta/pdf?condicion=regular")->assertOk();
    }

    public function test_mesa_fuera_de_periodo_no_permite_inscribirse(): void
    {
        [$persona, $usuario, $insc] = $this->altaAlumno();
        [$materia] = $this->materiasLibresDeCorrelativas($persona, $insc, 1);
        $this->historial($persona, $materia, $insc->id_anio_lectivo, 'Regular');
        $mesa = $this->mesa($materia, $insc->id_anio_lectivo, abierta: false);

        $this->actingAs($usuario)->post("/mesas-examen/{$mesa->id_mesa}/inscribirme")->assertSessionHasErrors('mesa');
        $this->assertFalse(InscripcionMesa::where('id_mesa', $mesa->id_mesa)->exists());
    }

    public function test_libres_acta_separada_y_tope_de_2_materias(): void
    {
        [$persona, $usuario, $insc] = $this->altaAlumno();
        $materias = $this->materiasLibresDeCorrelativas($persona, $insc, 3);
        $mesas = [];
        foreach ($materias as $m) {
            $this->historial($persona, $m, $insc->id_anio_lectivo, 'Libre');
            $mesas[] = $this->mesa($m, $insc->id_anio_lectivo);
        }

        $this->actingAs($usuario)->post("/mesas-examen/{$mesas[0]->id_mesa}/inscribirme")->assertSessionHasNoErrors();
        $this->post("/mesas-examen/{$mesas[1]->id_mesa}/inscribirme")->assertSessionHasNoErrors();
        $this->post("/mesas-examen/{$mesas[2]->id_mesa}/inscribirme")->assertSessionHasErrors('mesa'); // tercera libre: tope
        $this->assertSame('libre', InscripcionMesa::where('id_mesa', $mesas[0]->id_mesa)->value('condicion'));

        // Acta de libres: no aparece en la de regulares y un desaprobado sigue Libre.
        $secretario = $this->usuario('Secretario');
        $this->actingAs($secretario)->get("/admin/actas?mesa={$mesas[0]->id_mesa}&condicion=regular")->assertDontSee('ZZPRUEBA');
        $this->get("/admin/actas?mesa={$mesas[0]->id_mesa}&condicion=libre")->assertSee('ZZPRUEBA');

        $this->post("/admin/actas/{$mesas[0]->id_mesa}/cerrar", [
            'condicion' => 'libre',
            'notas' => [$persona->id_persona => ['nota_final' => 2, 'resultado' => 'desaprobado']],
        ])->assertSessionHasNoErrors();

        $this->assertTrue(Acta::where('id_mesa', $mesas[0]->id_mesa)->where('condicion', 'libre')->exists());
        $this->assertFalse(Acta::where('id_mesa', $mesas[0]->id_mesa)->where('condicion', 'regular')->exists());
        $this->assertSame('Libre', HistorialAlumno::where('id_persona_alumno', $persona->id_persona)->where('id_materia', $materias[0]->id_materia)->first()->condicion->nombre_condicion);
    }

    public function test_cobro_de_cuota_registra_ingreso_en_caja(): void
    {
        [$persona, , $insc] = $this->altaAlumno();
        CuotaAlumno::where('id_persona_alumno', $persona->id_persona)->delete();

        $cuota = (new CuotaAlumno([
            'id_persona_alumno' => $persona->id_persona, 'id_anio_lectivo' => $insc->id_anio_lectivo,
            'id_carrera' => $insc->id_carrera, 'id_mes' => 3,
        ]))->fill(['monto' => 15000, 'recargo' => 0, 'pagado' => false, 'fecha_vencimiento' => now()->addMonth()]);
        $cuota->save();

        $movimientosAntes = MovimientoCaja::count();
        $director = $this->usuario('Director');

        $this->actingAs($director)->post('/director/cuotas/cobrar', [
            'persona_id' => $persona->id_persona, 'fecha_pago' => today()->toDateString(), 'medio_pago' => 'Efectivo',
            'cuotas' => [$cuota->id_cuota ?? $cuota->getKey() => ['pagar' => '1']],
        ])->assertSessionHasNoErrors();

        $this->assertTrue((bool) $cuota->fresh()->pagado);
        $this->assertSame($movimientosAntes + 1, MovimientoCaja::count());
    }

    public function test_secretaria_que_tambien_es_docente_mismo_dni(): void
    {
        Mail::fake();
        $director = $this->usuario('Director');
        $dni = (string) random_int(30000000, 39999999);

        $this->actingAs($director)->post('/director/usuarios/nuevo', [
            'dni' => $dni, 'apellido' => 'Doblerol', 'nombre' => 'Ana', 'email' => "doble{$dni}@gmail.com",
            'id_rol' => \App\Models\Rol::where('nombre_rol', 'Secretario')->value('id_rol'),
        ])->assertSessionHasNoErrors();

        $secretario = $this->usuario('Secretario');
        $datosDocente = [
            'dni' => $dni, 'nombre' => 'Ana', 'apellido' => 'Doblerol', 'sexo' => array_key_first(\App\Models\Profesor::SEXOS),
            'fecha_nacimiento' => now()->subYears(40)->toDateString(),
            'id_localidad' => \App\Models\Localidad::value('id_localidad'),
            'id_especialidad' => [\App\Models\EspecialidadProfesor::value('id_especialidad')],
            'titulos' => [\App\Models\Titulo::value('id_titulo')],
        ];
        $this->actingAs($secretario)->post('/admin/profesores', $datosDocente)->assertSessionHasNoErrors();

        $this->assertSame(1, Persona::where('dni', $dni)->count(), 'tiene que ser una sola persona');
        $persona = Persona::where('dni', $dni)->first();
        $this->assertNotNull($persona->usuario);
        $this->assertNotNull($persona->profesor);

        // Mismo DNI con otro apellido: no se mezcla a dos personas.
        $this->post('/admin/profesores', ['apellido' => 'Otro'] + $datosDocente)->assertSessionHasErrors('dni');
    }

    public function test_modalidad_de_cursada(): void
    {
        [$persona, , $insc] = $this->altaAlumno();
        $secretario = $this->usuario('Secretario');

        foreach (['Libre', 'Recursante', 'Regular'] as $modalidad) {
            $this->actingAs($secretario)->put("/admin/alumnos/{$persona->id_persona}/modalidad", [
                'id_carrera' => $insc->id_carrera, 'modalidad' => $modalidad,
            ])->assertSessionHasNoErrors();
            $this->assertSame($modalidad, $insc->fresh()->condicion->nombre_condicion);
        }

        $this->put("/admin/alumnos/{$persona->id_persona}/modalidad", ['id_carrera' => $insc->id_carrera, 'modalidad' => 'Inventada'])
            ->assertSessionHasErrors('modalidad');
    }

    /** Libro y folio al cargar una materia, al rectificarla y en el estado curricular. */
    public function test_libro_y_folio_en_historial_y_rectificacion(): void
    {
        [$persona, $usuario, $insc] = $this->altaAlumno();
        [$materia] = $this->materiasLibresDeCorrelativas($persona, $insc, 1);

        $this->actingAs($this->usuario('Secretario'))->post('/admin/alumnos/historial/cargar', [
            'id_persona_alumno' => $persona->id_persona, 'id_materia' => $materia->id_materia,
            'id_anio_lectivo' => $insc->id_anio_lectivo, 'id_condicion' => CondicionAlumno::where('nombre_condicion', 'Regular')->value('id_condicion'),
            'fecha_ultima_modificacion' => today()->toDateString(), 'libro' => '3', 'folio' => '45',
        ])->assertSessionHasNoErrors();

        $historial = HistorialAlumno::where('id_persona_alumno', $persona->id_persona)->where('id_materia', $materia->id_materia)->firstOrFail();
        $this->assertSame(['3', '45'], [$historial->libro, $historial->folio]);
        $this->assertSame('L. 3 · F. 45', $historial->libro_folio);

        // Dirección la rectifica con aprobación en otro libro y folio.
        $this->actingAs($this->usuario('Director'))->put("/admin/alumnos/historial/cargar/{$historial->id_historial}", [
            'id_anio_lectivo' => $insc->id_anio_lectivo, 'id_condicion' => CondicionAlumno::where('nombre_condicion', 'Examen Final')->value('id_condicion'),
            'nota_cursada' => 7, 'fecha_ultima_modificacion' => today()->toDateString(),
            'libro' => '4', 'folio' => '12', 'motivo' => 'Rectificado por acta del libro 4',
        ])->assertSessionHasNoErrors();
        $this->assertSame(['4', '12'], [$historial->fresh()->libro, $historial->fresh()->folio]);

        // Se ve en la ficha, en el analítico PDF y en el estado académico del alumno.
        $this->get("/admin/alumnos/{$persona->id_persona}")->assertOk()->assertSee('L. 4 · F. 12');
        $this->get("/admin/alumnos/{$persona->id_persona}/historial/pdf")->assertOk();
        $this->actingAs($usuario)->get('/mi-estado-academico')->assertOk()->assertSee('L. 4 · F. 12');
    }

    public function test_filtro_de_recursantes(): void
    {
        [$recursante, , $insc] = $this->altaAlumno();
        [$regular] = $this->altaAlumno();
        $secretario = $this->usuario('Secretario');
        $this->actingAs($secretario)->put("/admin/alumnos/{$recursante->id_persona}/modalidad", [
            'id_carrera' => $insc->id_carrera, 'modalidad' => 'Recursante',
        ])->assertSessionHasNoErrors();

        $this->get('/admin/alumnos?modalidad=Recursante&q=Zzprueba')->assertOk()
            ->assertSee("DNI {$recursante->dni}")
            ->assertDontSee("DNI {$regular->dni}");
    }

    /** Secretaría elige varias materias para recursar; el alumno pasa a Recursante y se ve en la ficha. */
    public function test_recursar_varias_materias_y_regularidades(): void
    {
        [$persona, $usuario, $insc] = $this->altaAlumno();
        $activo = \App\Models\AnioLectivo::activo();
        $anterior = \App\Models\AnioLectivo::where('anio', $activo->anio - 1)->first();
        $anteAnterior = \App\Models\AnioLectivo::where('anio', $activo->anio - 2)->first();
        if (! $anterior || ! $anteAnterior) {
            $this->markTestSkipped('Hacen falta los dos años lectivos anteriores al activo.');
        }

        // Ingresó hace dos años: así un plazo de regularidad de 1 año ya venció.
        $insc->update(['id_anio_lectivo' => $anteAnterior->id_anio_lectivo]);
        [$libre, $vencida, $vigente] = $this->materiasLibresDeCorrelativas($persona, $insc, 3);
        $this->historial($persona, $libre, $anterior->id_anio_lectivo, 'Libre');
        $this->historial($persona, $vencida, $anterior->id_anio_lectivo, 'Regular');
        $this->historial($persona, $vigente, $anterior->id_anio_lectivo, 'Regular');
        HistorialAlumno::where('id_persona_alumno', $persona->id_persona)->where('id_materia', $vencida->id_materia)->update(['anios_plazo_regularidad' => 1]);
        HistorialAlumno::where('id_persona_alumno', $persona->id_persona)->where('id_materia', $vigente->id_materia)->update(['anios_plazo_regularidad' => 5]);

        $situacion = $persona->fresh()->situacionRegularidades();
        $this->assertSame([$vigente->id_materia], $situacion['vigentes']->pluck('id_materia')->all());
        $this->assertSame([$vencida->id_materia], $situacion['vencidas']->pluck('id_materia')->all());

        $secretario = $this->usuario('Secretario');
        $this->actingAs($secretario)->get("/admin/alumnos/{$persona->id_persona}/materias?carrera={$insc->id_carrera}")
            ->assertOk()->assertSee('Recursar');

        // Con la regularidad vigente no puede recursar.
        $this->post("/admin/alumnos/{$persona->id_persona}/materias", [
            'id_carrera' => $insc->id_carrera, 'recursar' => [$vigente->id_materia], 'confirmar_bloqueo' => 1,
        ])->assertSessionHasErrors('recursar');

        // La libre y la vencida, las dos de una vez.
        $this->post("/admin/alumnos/{$persona->id_persona}/materias", [
            'id_carrera' => $insc->id_carrera, 'recursar' => [$libre->id_materia, $vencida->id_materia], 'confirmar_bloqueo' => 1,
        ])->assertSessionHasNoErrors();

        $recursando = HistorialAlumno::where('id_persona_alumno', $persona->id_persona)->where('id_anio_lectivo', $activo->id_anio_lectivo)
            ->whereHas('condicion', fn ($q) => $q->where('nombre_condicion', CondicionAlumno::RECURSANDO))->pluck('id_materia')->sort()->values()->all();
        $this->assertSame(collect([$libre->id_materia, $vencida->id_materia])->sort()->values()->all(), $recursando);
        $this->assertSame(CondicionAlumno::RECURSANTE, $insc->fresh()->condicion->nombre_condicion);

        // Ya recursándola, la vencida deja de figurar como vencida.
        $this->assertTrue($persona->fresh()->situacionRegularidades()['vencidas']->isEmpty());

        $this->get("/admin/alumnos/{$persona->id_persona}?carrera={$insc->id_carrera}")->assertOk()
            ->assertSee('Recursadas y regularidades')->assertSee('Recursante');
        $this->actingAs($usuario)->get('/mi-estado-academico')->assertOk()->assertSee('Materias que recursás');
    }

    public function test_mesa_en_ciclo_lectivo_futuro(): void
    {
        $futuro = \App\Models\AnioLectivo::where('anio', '>', now()->year)->whereHas('estadoAnio', fn ($q) => $q->where('nombre_estado', 'Activo'))->first();
        $cerrado = \App\Models\AnioLectivo::whereHas('estadoAnio', fn ($q) => $q->where('nombre_estado', 'Cerrado'))->first();
        if (! $futuro || ! $cerrado) {
            $this->markTestSkipped('Hace falta un año lectivo futuro activo y uno cerrado.');
        }

        $datos = [
            'id_materia' => Materia::value('id_materia'), 'id_turno' => TurnoExamen::value('id_turno'), 'id_llamado' => LlamadoExamen::value('id_llamado'),
            'fecha_inicio_inscripcion' => "{$futuro->anio}-02-01", 'fecha_fin_inscripcion' => "{$futuro->anio}-02-05", 'fecha_examen' => "{$futuro->anio}-02-20",
        ];
        $this->actingAs($this->usuario('Secretario'))->get('/admin/mesas/nueva')->assertOk()->assertSee('próximo ciclo');

        $this->post('/admin/mesas', $datos + ['id_anio_lectivo' => $futuro->id_anio_lectivo])->assertSessionHasNoErrors();
        $this->assertTrue(MesaExamen::where('id_anio_lectivo', $futuro->id_anio_lectivo)->where('fecha_examen', "{$futuro->anio}-02-20")->exists());

        // En un ciclo cerrado no se programan mesas.
        $this->post('/admin/mesas', $datos + ['id_anio_lectivo' => $cerrado->id_anio_lectivo])->assertSessionHasErrors('id_anio_lectivo');
    }

    public function test_egreso_de_caja(): void
    {
        $director = $this->usuario('Director');
        $concepto = ConceptoCaja::whereHas('tipoMovimiento', fn ($q) => $q->where('nombre_tipo', 'Egreso'))
            ->where('nombre_concepto', '!=', MovimientoCaja::HONORARIOS_DOCENTES)->firstOrFail();

        $antes = MovimientoCaja::count();
        $this->actingAs($director)->post('/director/caja/egresos', [
            'id_concepto' => $concepto->id_concepto, 'concepto' => 'Resmas de papel', 'monto' => 2500.50,
            'fecha_movimiento' => today()->toDateString(),
        ])->assertSessionHasNoErrors();

        $this->assertSame($antes + 1, MovimientoCaja::count());
        $this->get('/director/caja/pdf')->assertOk();
        $this->get('/director/caja/excel')->assertOk();
    }
}
