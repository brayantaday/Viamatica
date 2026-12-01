<?php

use App\Http\Controllers\Api\AutenticacionController;
use App\Http\Controllers\Api\CargaMasivaController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\MenuController;
use App\Http\Controllers\Api\PerfilController;
use App\Http\Controllers\Api\PersonaController;
use App\Http\Controllers\Api\UsuarioController;
use App\Http\Middleware\RequiereRolAdministrador;
use App\Http\Middleware\ValidarSesionActiva;
use Illuminate\Support\Facades\Route;

Route::middleware('throttle:10,1')->prefix('auth')->group(function (): void {
    Route::post('/login', [AutenticacionController::class, 'iniciarSesion']);
    Route::post('/recuperar-contrasena', [AutenticacionController::class, 'solicitarRecuperacion']);
    Route::post('/restablecer-contrasena', [AutenticacionController::class, 'restablecerContrasena']);
});

Route::middleware(['auth:sanctum', ValidarSesionActiva::class])->group(function (): void {
    Route::get('/menu', [MenuController::class, 'index']);
    Route::get('/perfil', [PerfilController::class, 'show']);
    Route::put('/perfil', [PerfilController::class, 'update']);
    Route::get('/auth/usuario', [AutenticacionController::class, 'usuarioActual']);
    Route::post('/auth/logout', [AutenticacionController::class, 'cerrarSesion']);
    Route::get('/user', [AutenticacionController::class, 'usuarioActual']);

    Route::middleware(RequiereRolAdministrador::class)->group(function (): void {
        Route::post('/carga-masiva', [CargaMasivaController::class, 'store']);
        Route::get('/dashboard', [DashboardController::class, 'index']);
        Route::apiResource('personas', PersonaController::class);
        Route::apiResource('usuarios', UsuarioController::class);
    });
});
