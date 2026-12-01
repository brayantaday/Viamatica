<?php

namespace App\Http\Middleware;

use App\Models\Sesion;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ValidarSesionActiva
{
    public function handle(Request $request, Closure $next): Response
    {
        $usuario = $request->user();
        $token = $usuario?->currentAccessToken();

        $tokenEnClaro = $request->bearerToken();

        if ($token && $tokenEnClaro) {
            $sesionActiva = Sesion::query()
                    ->where('usuario_id', $usuario->getKey())
                    ->where('token_hash', hash('sha256', $tokenEnClaro))
                    ->whereNull('revocada_en')
                    ->where('expira_en', '>', now())
                    ->exists();

            abort_unless($sesionActiva, Response::HTTP_UNAUTHORIZED, 'La sesión expiró o fue revocada.');
        }

        return $next($request);
    }
}
