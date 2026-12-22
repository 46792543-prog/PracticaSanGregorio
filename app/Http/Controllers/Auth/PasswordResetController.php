<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Mail\CodigoRecuperacionMail;
use App\Models\ConfiguracionInstitucion;
use App\Models\Usuario;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

class PasswordResetController extends Controller
{
    private const CODIGO_VIGENCIA_MINUTOS = 15;

    private const MAX_INTENTOS_CODIGO = 5;

    public function solicitarForm(): View
    {
        return view('auth.recuperar-email', ['config' => ConfiguracionInstitucion::first()]);
    }

    public function solicitar(Request $request): RedirectResponse
    {
        $request->validate(['email' => ['required', 'email', 'max:100']]);

        // No revelamos si el email existe o no: siempre se avanza al mismo paso
        // siguiente, y solo se genera/registra un código si la cuenta es real.
        $usuario = Usuario::where('email', $request->email)->first();
        $codigo = null;

        if ($usuario) {
            $codigo = (string) random_int(100000, 999999);

            DB::table('password_resets')->updateOrInsert(
                ['email' => $usuario->email],
                ['token' => Hash::make($codigo), 'created_at' => now()]
            );

            // Si el correo falla no se muestra un error: eso delataría que la
            // cuenta existe (con un email inventado nunca fallaría).
            try {
                Mail::to($usuario->email)->send(new CodigoRecuperacionMail($codigo));
            } catch (\Throwable $e) {
                report($e);
            }
        }

        // El código solo se muestra en pantalla (modo demo sin servidor de correo)
        // cuando el entorno es local Y la petición viene de la propia máquina,
        // para que no quede expuesto ante quien adivine un email ajeno en producción.
        $mostrarCodigoEnPantalla = false;

        session([
            'password_reset_email' => $request->email,
            'password_reset_codigo_demo' => $mostrarCodigoEnPantalla ? $codigo : null,
        ]);

        return redirect()->route('password.verificar');
    }

    public function verificarForm(): View|RedirectResponse
    {
        if (! session('password_reset_email')) {
            return redirect()->route('password.solicitar');
        }

        return view('auth.recuperar-verificar', [
            'email' => session('password_reset_email'),
            'codigoDemo' => session('password_reset_codigo_demo'),
            'config' => ConfiguracionInstitucion::first(),
        ]);
    }

    public function verificar(Request $request): RedirectResponse
    {
        $request->validate(['codigo' => ['required', 'digits:6']]);

        $email = session('password_reset_email');
        abort_unless($email, 419);

        $registro = DB::table('password_resets')->where('email', $email)->first();

        // Se compara contra la hora de vencimiento (no con diffInMinutes: desde
        // Carbon 3 esa resta tiene signo y daría negativa, y el código no vencería nunca).
        $vencido = ! $registro || Carbon::parse($registro->created_at)->addMinutes(self::CODIGO_VIGENCIA_MINUTOS)->isPast();

        // Tope de intentos por cuenta (no solo por IP): con 6 dígitos, alguien
        // que cambie de IP podría ir probando códigos. Al quinto error el
        // código se anula y hay que pedir uno nuevo.
        $claveIntentos = 'codigo-recuperacion|' . mb_strtolower($email);

        if ($vencido || ! Hash::check($request->codigo, $registro->token)) {
            RateLimiter::hit($claveIntentos, self::CODIGO_VIGENCIA_MINUTOS * 60);

            if (RateLimiter::tooManyAttempts($claveIntentos, self::MAX_INTENTOS_CODIGO)) {
                DB::table('password_resets')->where('email', $email)->delete();
                RateLimiter::clear($claveIntentos);

                return back()->withErrors(['codigo' => 'Ingresaste un código incorrecto demasiadas veces. Pedí un código nuevo.']);
            }

            return back()->withErrors(['codigo' => 'El código ingresado no es válido o expiró.']);
        }

        RateLimiter::clear($claveIntentos);
        $request->session()->regenerate();
        session(['password_reset_verificado' => true]);

        return redirect()->route('password.nueva');
    }

    public function nuevaForm(): View|RedirectResponse
    {
        if (! session('password_reset_verificado')) {
            return redirect()->route('password.solicitar');
        }

        return view('auth.recuperar-clave', ['config' => ConfiguracionInstitucion::first()]);
    }

    public function nueva(Request $request): RedirectResponse
    {
        abort_unless(session('password_reset_verificado'), 419);

        $request->validate([
            'password' => ['required', 'confirmed', Password::min(8)->letters()->numbers()],
        ]);

        $email = session('password_reset_email');
        $usuario = Usuario::where('email', $email)->firstOrFail();
        $usuario->update(['password' => Hash::make($request->password)]);

        DB::table('password_resets')->where('email', $email)->delete();
        session()->forget(['password_reset_email', 'password_reset_codigo_demo', 'password_reset_verificado']);

        return redirect()->route('login')->with('status', 'Tu contraseña se actualizó correctamente. Ya podés iniciar sesión.');
    }
}
