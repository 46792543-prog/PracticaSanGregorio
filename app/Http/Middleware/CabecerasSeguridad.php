<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Cabeceras de seguridad básicas en todas las respuestas:
 *  - X-Frame-Options: ningún otro sitio puede mostrar el sistema dentro de un
 *    marco (evita que engañen al usuario para que haga clic sin saber dónde).
 *  - X-Content-Type-Options: el navegador no "adivina" el tipo de un archivo
 *    (un documento subido no se puede ejecutar como si fuera una página).
 *  - Referrer-Policy: las direcciones internas no se pasan a sitios externos.
 *  - Permissions-Policy: la página no pide cámara, micrófono ni ubicación.
 *  - Strict-Transport-Security: solo si ya se entró por HTTPS, el navegador
 *    sigue usando HTTPS en las próximas visitas.
 */
class CabecerasSeguridad
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');

        if ($request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000');
        }

        return $response;
    }
}
