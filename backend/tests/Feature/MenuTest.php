<?php

use App\Models\Opcion;
use App\Models\Rol;
use App\Models\Usuario;
use Database\Seeders\MenuSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

test('el menu requiere autenticacion', function () {
    $this->getJson('/api/menu')->assertUnauthorized();
});

test('el administrador ve sus opciones ordenadas y el seeder puede repetirse', function () {
    $this->seed(MenuSeeder::class);
    $this->seed(MenuSeeder::class);
    $usuario = Usuario::factory()->create();
    $usuario->roles()->attach(Rol::query()->where('nombre', 'Administrador')->firstOrFail());
    Sanctum::actingAs($usuario);

    $this->getJson('/api/menu')->assertOk()->assertJsonCount(5, 'data')
        ->assertJsonPath('data.0.ruta', '/')
        ->assertJsonPath('data.1.ruta', '/mi-perfil')
        ->assertJsonPath('data.2.ruta', '/dashboard')
        ->assertJsonPath('data.3.ruta', '/usuarios')
        ->assertJsonPath('data.4.ruta', '/carga-masiva');

    expect(Rol::count())->toBe(2)->and(Opcion::count())->toBe(5);
});

test('el usuario solo ve las opciones comunes y roles multiples no duplican opciones', function () {
    $this->seed(MenuSeeder::class);
    $usuario = Usuario::factory()->create();
    $rolUsuario = Rol::query()->where('nombre', 'Usuario')->firstOrFail();
    $usuario->roles()->attach($rolUsuario);
    Sanctum::actingAs($usuario);

    $this->getJson('/api/menu')->assertOk()->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.ruta', '/')
        ->assertJsonPath('data.1.ruta', '/mi-perfil');

    $usuario->roles()->attach(Rol::query()->where('nombre', 'Administrador')->firstOrFail());
    $this->getJson('/api/menu')->assertOk()->assertJsonCount(5, 'data');
});

test('se excluyen roles y opciones inactivos y no se conceden permisos sin rol', function () {
    $this->seed(MenuSeeder::class);
    $usuario = Usuario::factory()->create();
    Sanctum::actingAs($usuario);
    $this->getJson('/api/menu')->assertOk()->assertJsonCount(0, 'data');

    $rol = Rol::query()->where('nombre', 'Usuario')->firstOrFail();
    $usuario->roles()->attach($rol);
    Opcion::query()->where('ruta', '/mi-perfil')->update(['activa' => false]);
    $this->getJson('/api/menu')->assertOk()->assertJsonCount(1, 'data');

    $rol->update(['activo' => false]);
    $this->getJson('/api/menu')->assertOk()->assertJsonCount(0, 'data');
});
