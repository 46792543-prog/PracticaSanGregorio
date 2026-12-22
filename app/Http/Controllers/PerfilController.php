<?php

namespace App\Http\Controllers;

use App\Rules\EmailValido;
use App\Models\DocumentoRequisito;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PerfilController extends Controller
{
    public function edit(): View
    {
        $usuario = Auth::user();
        $alumno = $usuario->persona;
        $alumno->setRelation('usuario', $usuario);
        $carreraId = $alumno->inscripcionesCarrera()->value('id_carrera');

        $documentos = DocumentoRequisito::orderBy('nombre_documento')
            ->where(fn ($q) => $q->whereNull('id_carrera')->orWhere('id_carrera', $carreraId))
            ->with(['controlDocumentacion' => fn ($q) => $q->where('id_persona_alumno', $alumno->id_persona)])
            ->get()
            ->map(function (DocumentoRequisito $documento) {
                $documento->miEntrega = $documento->controlDocumentacion->first();
                $documento->estado_alumno = strtolower($documento->miEntrega?->estadoDocumento?->nombre_estado ?? 'pendiente');

                return $documento;
            });

        $primerIngreso = $documentos->where('es_obligatorio', true)
            ->contains(fn ($d) => in_array($d->estado_alumno, ['pendiente', 'rechazado']));

        return view('mis-datos.index', [
            'alumno' => $alumno,
            'documentos' => $documentos,
            'primerIngreso' => $primerIngreso,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $usuario = Auth::user();
        $alumno = $usuario->persona;

        // Nombre, apellido y DNI no se aceptan desde acá aunque vengan en el
        // pedido: son los datos oficiales de actas y analíticos, y los
        // corrige secretaría (AlumnoController::actualizarDatos).
        $datos = $request->validate([
            'fecha_nacimiento' => ['nullable', 'date', 'before:today'],
            'telefono' => ['nullable', 'string', 'max:15', 'regex:/^[0-9+\-\s()]+$/'],
            'direccion' => ['nullable', 'string', 'max:35', 'regex:/^[\pL0-9\s]+$/u'],
            'email' => ['required', new EmailValido, 'max:25', Rule::unique('usuario', 'email')->ignore($usuario->id_usuario, 'id_usuario')],
        ]);

        $email = $datos['email'];
        unset($datos['email']);

        // Cambiar el email permite después recuperar la cuenta con él: se pide
        // la contraseña para que alguien con la sesión abierta (ej. una PC
        // compartida) no pueda quedarse con la cuenta.
        if (mb_strtolower($email) !== mb_strtolower($usuario->email)) {
            $request->validate(
                ['password_actual' => ['required', 'string', 'current_password']],
                [
                    'password_actual.required' => 'Para cambiar el email ingresá tu contraseña actual.',
                    'password_actual.current_password' => 'La contraseña actual no es correcta.',
                ]
            );
        }

        $alumno->update($datos);
        $usuario->update(['email' => $email]);

        return redirect()->route('mis-datos.edit')->with('status', 'Tus datos se guardaron correctamente.');
    }
}
