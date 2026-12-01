<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\PersonaRequest;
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

        $consulta = Persona::query()->with('usuario:id,usuario,correo,persona_id');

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
        return response()->json($persona->load('usuario:id,usuario,correo,persona_id'));
    }

    public function update(PersonaRequest $request, Persona $persona): JsonResponse
    {
        $persona->update($request->validated());

        return response()->json($persona->fresh()->load('usuario:id,usuario,correo,persona_id'));
    }

    public function destroy(Persona $persona): JsonResponse|Response
    {
        $eliminada = DB::transaction(function () use ($persona): bool {
            $personaBloqueada = Persona::query()
                ->lockForUpdate()
                ->findOrFail($persona->id);

            if ($personaBloqueada->usuario()->exists()) {
                return false;
            }

            $personaBloqueada->delete();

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
