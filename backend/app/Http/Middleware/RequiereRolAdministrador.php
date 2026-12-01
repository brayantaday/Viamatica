<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequiereRolAdministrador
{
    public function handle(Request $request, Closure $next): Response
    {
        $usuario = $request->user();

        abort_unless(
            $usuario && $usuario->roles()
                ->where('roles.nombre', 'Administrador')
                ->where('roles.activo', true)
                ->exists(),
            Response::HTTP_FORBIDDEN,
            'Se requiere el rol de administrador.'
        );

        return $next($request);
    }
}
