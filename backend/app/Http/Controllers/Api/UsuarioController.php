<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\UsuarioActualizarRequest;
use App\Http\Requests\UsuarioCrearRequest;
use App\Models\AuditoriaAccion;
use App\Models\Persona;
use App\Models\Sesion;
use App\Models\Usuario;
use App\Services\UsuarioService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class UsuarioController extends Controller
{
    public function __construct(private readonly UsuarioService $usuarios) {}

    public function index(Request $request): JsonResponse
    {
        $filtros = $request->validate([
            'buscar' => ['sometimes', 'string', 'max:100'],
            'estado' => ['sometimes', 'string', 'in:activo,inactivo,bloqueado'],
            'rol_id' => ['sometimes', 'integer', 'exists:roles,id'],
            'por_pagina' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $consulta = Usuario::query()->with([
            'persona:id,nombres,apellidos,identificacion,fecha_nacimiento',
            'roles:id,nombre',
        ])->whereDoesntHave('roles', function ($roles): void {
            $roles->where('roles.nombre', 'Administrador');
        });

        if (! empty($filtros['buscar'])) {
            $termino = '%'.$filtros['buscar'].'%';
            $consulta->where(function ($consulta) use ($termino): void {
                $consulta->where('usuario', 'like', $termino)
                    ->orWhere('correo', 'like', $termino)
                    ->orWhereHas('persona', function ($personas) use ($termino): void {
                        $personas->where('nombres', 'like', $termino)
                            ->orWhere('apellidos', 'like', $termino)
                            ->orWhere('identificacion', 'like', $termino);
                    });
            });
        }

        if (! empty($filtros['estado'])) {
            $consulta->where('estado', $filtros['estado']);
        }

        if (! empty($filtros['rol_id'])) {
            $consulta->whereHas('roles', fn ($roles) => $roles->whereKey($filtros['rol_id']));
        }

        return response()->json(
            $consulta->orderBy('id')->paginate($filtros['por_pagina'] ?? 15)
        );
    }

    public function store(UsuarioCrearRequest $request): JsonResponse
    {
        $usuario = $this->usuarios->crear($request->validated());

        return response()->json(
            $usuario->load(['persona', 'roles:id,nombre']),
            Response::HTTP_CREATED
        );
    }

    public function show(Usuario $usuario): JsonResponse
    {
        $this->impedirGestionDeAdministrador($usuario);

        return response()->json($usuario->load(['persona', 'roles:id,nombre']));
    }

    public function update(UsuarioActualizarRequest $request, Usuario $usuario): JsonResponse
    {
        $datos = $request->validated();

        $usuario = DB::transaction(function () use ($datos, $usuario, $request): Usuario {
            $usuario = Usuario::query()->lockForUpdate()->findOrFail($usuario->id);
            $this->impedirGestionDeAdministrador($usuario);
            $estadoAnterior = $usuario->estado;
            if (isset($datos['persona'])) {
                $usuario->persona()->update($datos['persona']);
            } elseif (isset($datos['persona_id'])) {
                Persona::query()->lockForUpdate()->findOrFail($datos['persona_id']);
                $personaOcupada = Usuario::withTrashed()
                    ->where('persona_id', $datos['persona_id'])
                    ->whereKeyNot($usuario->id)
                    ->exists();

                if ($personaOcupada) {
                    throw ValidationException::withMessages([
                        'persona_id' => 'La persona ya tiene un usuario asociado.',
                    ]);
                }

                $usuario->persona_id = $datos['persona_id'];
            }

            unset($datos['persona'], $datos['persona_id']);

            if (($datos['estado'] ?? null) === 'activo' && $usuario->estado === 'bloqueado') {
                $usuario->intentos_fallidos = 0;
                $usuario->bloqueado_hasta = null;
            }

            $usuario->fill($datos)->save();

            if ($estadoAnterior !== $usuario->estado) {
                AuditoriaAccion::query()->create([
                    'usuario_id' => $request->user()->id,
                    'accion' => 'cambio_estado_usuario',
                    'recurso' => 'usuario',
                    'recurso_id' => (string) $usuario->id,
                    'cambios' => [
                        'estado' => [
                            'anterior' => $estadoAnterior,
                            'nuevo' => $usuario->estado,
                        ],
                    ],
                    'ip' => $request->ip(),
                    'agente_usuario' => $request->userAgent(),
                ]);
            }

            return $usuario;
        });

        return response()->json($usuario->fresh()->load(['persona', 'roles:id,nombre']));
    }

    public function destroy(Request $request, Usuario $usuario): JsonResponse|Response
    {
        DB::transaction(function () use ($usuario, $request): void {
            $usuario = Usuario::query()->lockForUpdate()->findOrFail($usuario->id);
            $this->impedirGestionDeAdministrador($usuario);
            $usuario->tokens()->delete();
            Sesion::query()->where('usuario_id', $usuario->id)
                ->whereNull('revocada_en')->update(['revocada_en' => now()]);
            DB::table('password_reset_tokens')->where('email', $usuario->correo)->delete();
            $usuario->delete();
            AuditoriaAccion::query()->create([
                'usuario_id' => $request->user()->id,
                'accion' => 'eliminacion_usuario',
                'recurso' => 'usuario',
                'recurso_id' => (string) $usuario->id,
                'ip' => $request->ip(),
                'agente_usuario' => $request->userAgent(),
            ]);
        });

        return response()->noContent();
    }

    private function impedirGestionDeAdministrador(Usuario $usuario): void
    {
        abort_if(
            $usuario->roles()
                ->where('roles.nombre', 'Administrador')
                ->exists(),
            Response::HTTP_FORBIDDEN,
            'No está permitido modificar o consultar cuentas de administrador.'
        );
    }
}
