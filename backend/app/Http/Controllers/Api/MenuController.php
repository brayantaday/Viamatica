<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Opcion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MenuController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $usuario = $request->user();

        $opciones = Opcion::query()
            ->where('activa', true)
            ->whereHas('roles', function ($roles) use ($usuario): void {
                $roles->where('roles.activo', true)
                    ->whereHas('usuarios', fn ($usuarios) => $usuarios->where('usuarios.id', $usuario->id));
            })
            ->orderBy('orden')
            ->orderBy('id')
            ->get(['id', 'nombre', 'ruta', 'icono', 'orden', 'opcion_padre_id']);

        return response()->json(['data' => $opciones]);
    }
}
