<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\EventoAutenticacion;
use App\Models\Sesion;
use App\Models\Usuario;
use Illuminate\Http\JsonResponse;

class DashboardController extends Controller
{
    public function index(): JsonResponse
    {
        $estados = Usuario::query()
            ->selectRaw('estado, COUNT(*) as cantidad')
            ->groupBy('estado')
            ->pluck('cantidad', 'estado');

        $total = (int) $estados->sum();
        $activas = (int) $estados->get('activo', 0);
        $inactivas = (int) $estados->get('inactivo', 0);
        $bloqueadas = (int) $estados->get('bloqueado', 0);

        $resultados = EventoAutenticacion::query()
            ->where('tipo', 'inicio_sesion')
            ->whereIn('resultado', ['fallido', 'bloqueado'])
            ->selectRaw('resultado, COUNT(*) as cantidad')
            ->groupBy('resultado')
            ->pluck('cantidad', 'resultado');

        $fallidos = (int) $resultados->get('fallido', 0);
        $bloqueados = (int) $resultados->get('bloqueado', 0);

        return response()->json([
            'cuentas' => [
                'total' => $total,
                'activas' => $activas,
                'inactivas' => $inactivas,
                'bloqueadas' => $bloqueadas,
                'otros_estados' => $total - $activas - $inactivas - $bloqueadas,
            ],
            'sesiones' => [
                'vigentes' => Sesion::query()
                    ->whereNull('revocada_en')
                    ->where('expira_en', '>', now())
                    ->count(),
            ],
            'intentos_acceso' => [
                'rechazados' => $fallidos + $bloqueados,
                'fallidos' => $fallidos,
                'bloqueados' => $bloqueados,
            ],
        ]);
    }
}
