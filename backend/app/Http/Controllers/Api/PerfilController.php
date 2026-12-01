<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ActualizarPerfilRequest;
use App\Models\AuditoriaAccion;
use App\Models\Usuario;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PerfilController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        return response()->json($request->user()->load(['persona', 'roles:id,nombre']));
    }

    public function update(ActualizarPerfilRequest $request): JsonResponse
    {
        $datos = $request->validated();

        try {
            $usuario = DB::transaction(function () use ($request, $datos): Usuario {
                $usuario = Usuario::query()->lockForUpdate()->findOrFail($request->user()->id);
                $persona = $usuario->persona()->lockForUpdate()->firstOrFail();
                $campos = [];

                if ($usuario->usuario !== $datos['usuario']) {
                    $campos[] = 'usuario';
                    $usuario->usuario = $datos['usuario'];
                    $usuario->save();
                }

                foreach (['nombres', 'apellidos', 'fecha_nacimiento'] as $campo) {
                    $anterior = $campo === 'fecha_nacimiento'
                        ? $persona->fecha_nacimiento?->format('Y-m-d')
                        : $persona->{$campo};
                    if ($anterior !== $datos[$campo]) {
                        $campos[] = $campo;
                        $persona->{$campo} = $datos[$campo];
                    }
                }

                if ($persona->isDirty()) {
                    $persona->save();
                }

                if ($campos !== []) {
                    AuditoriaAccion::query()->create([
                        'usuario_id' => $usuario->id,
                        'accion' => 'actualizacion_perfil',
                        'recurso' => 'usuario',
                        'recurso_id' => (string) $usuario->id,
                        'cambios' => ['campos' => $campos],
                        'ip' => $request->ip(),
                        'agente_usuario' => $request->userAgent(),
                    ]);
                }

                return $usuario->load(['persona', 'roles:id,nombre']);
            });
        } catch (UniqueConstraintViolationException $exception) {
            if (Usuario::query()->where('usuario', $datos['usuario'])
                ->where('id', '!=', $request->user()->id)->exists()) {
                throw ValidationException::withMessages([
                    'usuario' => 'El nombre de usuario ya está registrado.',
                ]);
            }

            throw $exception;
        }

        return response()->json($usuario);
    }
}
