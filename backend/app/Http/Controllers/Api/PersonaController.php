<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\PersonaRequest;
use App\Models\AuditoriaAccion;
use App\Models\Persona;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

class PersonaController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $filtros = $request->validate([
            'buscar' => ['sometimes', 'string', 'max:100'],
            'por_pagina' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $consulta = Persona::query()->with(['usuario' => fn ($usuario) => $usuario->withTrashed()
            ->select('id', 'usuario', 'correo', 'persona_id', 'deleted_at')]);

        if (! empty($filtros['buscar'])) {
            $termino = '%'.$filtros['buscar'].'%';
            $consulta->where(function ($consulta) use ($termino): void {
                $consulta->where('nombres', 'like', $termino)
                    ->orWhere('apellidos', 'like', $termino)
                    ->orWhere('identificacion', 'like', $termino);
            });
        }

        return response()->json(
            $consulta->orderBy('id')->paginate($filtros['por_pagina'] ?? 15)
        );
    }

    public function store(PersonaRequest $request): JsonResponse
    {
        $persona = Persona::query()->create($request->validated());

        return response()->json($persona, Response::HTTP_CREATED);
    }

    public function show(Persona $persona): JsonResponse
    {
        return response()->json($persona->load(['usuario' => fn ($usuario) => $usuario->withTrashed()
            ->select('id', 'usuario', 'correo', 'persona_id', 'deleted_at')]));
    }

    public function update(PersonaRequest $request, Persona $persona): JsonResponse
    {
        $persona->update($request->validated());

        return response()->json($persona->fresh()->load(['usuario' => fn ($usuario) => $usuario->withTrashed()
            ->select('id', 'usuario', 'correo', 'persona_id', 'deleted_at')]));
    }

    public function destroy(Request $request, Persona $persona): JsonResponse|Response
    {
        $eliminada = DB::transaction(function () use ($persona, $request): bool {
            $personaBloqueada = Persona::query()
                ->lockForUpdate()
                ->findOrFail($persona->id);

            if ($personaBloqueada->usuario()->exists()) {
                return false;
            }

            $personaBloqueada->delete();
            AuditoriaAccion::query()->create([
                'usuario_id' => $request->user()->id,
                'accion' => 'eliminacion_persona',
                'recurso' => 'persona',
                'recurso_id' => (string) $personaBloqueada->id,
                'ip' => $request->ip(),
                'agente_usuario' => $request->userAgent(),
            ]);

            return true;
        });

        if (! $eliminada) {
            return response()->json([
                'mensaje' => 'No se puede eliminar una persona que tiene un usuario asociado.',
            ], Response::HTTP_CONFLICT);
        }

        return response()->noContent();
    }
}
