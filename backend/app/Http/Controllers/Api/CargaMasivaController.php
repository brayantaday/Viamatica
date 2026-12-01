<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\CargaMasivaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\File;
use Illuminate\Validation\ValidationException;

class CargaMasivaController extends Controller
{
    public function store(Request $request, CargaMasivaService $carga): JsonResponse
    {
        $datos = $request->validate([
            'archivo' => ['required', File::types(['csv', 'xlsx'])->max('2mb')],
        ]);
        $extension = strtolower($datos['archivo']->getClientOriginalExtension());
        if (! in_array($extension, ['csv', 'xlsx'], true)) {
            throw ValidationException::withMessages(['archivo' => 'El archivo debe ser CSV o XLSX.']);
        }

        return response()->json($carga->procesar($datos['archivo'], $request));
    }
}
