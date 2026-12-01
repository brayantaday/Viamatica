<?php

use App\Models\EventoAutenticacion;
use App\Models\Rol;
use App\Models\Sesion;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

test('el dashboard exige autenticacion y rol administrador activo', function () {
    $this->getJson('/api/dashboard')->assertUnauthorized();

    $usuario = Usuario::factory()->create();
    $rol = Rol::query()->create(['nombre' => 'Administrador', 'activo' => false]);
    $usuario->roles()->attach($rol);
    Sanctum::actingAs($usuario);
    $this->getJson('/api/dashboard')->assertForbidden();

    $usuario->roles()->detach($rol);
    $usuario->roles()->attach(Rol::query()->create(['nombre' => 'Usuario']));
    $this->getJson('/api/dashboard')->assertForbidden();
});

test('el administrador ve los indicadores calculados sin exponer datos sensibles', function () {
    $admin = Usuario::factory()->create(['estado' => 'activo']);
    $admin->roles()->attach(Rol::query()->create(['nombre' => 'Administrador', 'activo' => true]));
    $inactivo = Usuario::factory()->create(['estado' => 'inactivo']);
    $bloqueado = Usuario::factory()->create(['estado' => 'bloqueado']);
    Usuario::factory()->create(['estado' => 'otro']);
    Sanctum::actingAs($admin);

    foreach ([
        [$admin, now()->addHour(), null],
        [$inactivo, now()->subMinute(), null],
        [$bloqueado, now()->addHour(), now()],
    ] as $indice => [$usuario, $expira, $revocada]) {
        Sesion::query()->create([
            'usuario_id' => $usuario->id,
            'token_hash' => hash('sha256', "token-{$indice}"),
            'expira_en' => $expira,
            'revocada_en' => $revocada,
        ]);
    }

    foreach ([
        ['inicio_sesion', 'fallido'],
        ['inicio_sesion', 'fallido'],
        ['inicio_sesion', 'bloqueado'],
        ['inicio_sesion', 'exitoso'],
        ['recuperacion_solicitada', 'fallido'],
    ] as [$tipo, $resultado]) {
        EventoAutenticacion::query()->create([
            'usuario_id' => $admin->id,
            'tipo' => $tipo,
            'resultado' => $resultado,
            'correo_intentado' => 'privado@example.com',
        ]);
    }

    $this->getJson('/api/dashboard')->assertOk()->assertExactJson([
        'cuentas' => [
            'total' => 4, 'activas' => 1, 'inactivas' => 1,
            'bloqueadas' => 1, 'otros_estados' => 1,
        ],
        'sesiones' => ['vigentes' => 1],
        'intentos_acceso' => ['rechazados' => 3, 'fallidos' => 2, 'bloqueados' => 1],
    ]);
});

test('el dashboard devuelve ceros para datos que aun no existen', function () {
    $admin = Usuario::factory()->create();
    $admin->roles()->attach(Rol::query()->create(['nombre' => 'Administrador']));
    Sanctum::actingAs($admin);

    $this->getJson('/api/dashboard')->assertOk()
        ->assertJsonPath('cuentas.total', 1)
        ->assertJsonPath('cuentas.inactivas', 0)
        ->assertJsonPath('sesiones.vigentes', 0)
        ->assertJsonPath('intentos_acceso.rechazados', 0);
});
