<?php

use App\Models\Persona;
use App\Models\Rol;
use App\Models\Usuario;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\MenuSeeder;
use Database\Seeders\UsuariosDemostracionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

test('el seeder predeterminado crea las cuentas de demostracion y sus roles', function () {
    $this->seed(DatabaseSeeder::class);

    foreach ([
        ['AdminDemo1', 'DemoAdmin123!', 'Administrador', 5],
        ['UsuarioDemo1', 'DemoUsuario123!', 'Usuario', 2],
    ] as [$nombre, $contrasena, $rol, $opciones]) {
        $usuario = Usuario::query()->where('usuario', $nombre)->firstOrFail();
        expect(Hash::check($contrasena, $usuario->contrasena))->toBeTrue()
            ->and($usuario->roles->pluck('nombre')->all())->toBe([$rol]);
        $token = $this->postJson('/api/auth/login', [
            'identificador' => $nombre, 'contrasena' => $contrasena,
        ])->assertOk()->json('token');
        app('auth')->forgetGuards();
        $this->withToken($token)->getJson('/api/menu')->assertOk()->assertJsonCount($opciones, 'data');
        app('auth')->forgetGuards();
    }

    expect(Usuario::count())->toBe(2)->and(Persona::count())->toBe(2);
});

test('repetir el seeder no sobrescribe contrasenas, datos o roles', function () {
    $this->seed(DatabaseSeeder::class);
    $admin = Usuario::query()->where('usuario', 'AdminDemo1')->firstOrFail();
    $admin->update(['contrasena' => 'CambioSeguro123!', 'estado' => 'inactivo']);
    $admin->roles()->detach();

    $this->seed(DatabaseSeeder::class);
    $admin->refresh();
    expect(Usuario::count())->toBe(2)->and(Persona::count())->toBe(2)
        ->and(Hash::check('CambioSeguro123!', $admin->contrasena))->toBeTrue()
        ->and($admin->estado)->toBe('inactivo')
        ->and($admin->roles()->count())->toBe(0);
});

test('un conflicto en la segunda cuenta revierte la creacion de la primera', function () {
    $this->seed(MenuSeeder::class);
    $persona = Persona::factory()->create(['identificacion' => '9182736402']);

    expect(fn () => $this->seed(UsuariosDemostracionSeeder::class))
        ->toThrow(RuntimeException::class, 'ya está reservado');

    expect(Usuario::count())->toBe(0)->and(Persona::count())->toBe(1)
        ->and($persona->fresh())->not->toBeNull();
});

test('un registro eliminado no se restaura ni recibe permisos', function () {
    $this->seed(DatabaseSeeder::class);
    $admin = Usuario::query()->where('usuario', 'AdminDemo1')->firstOrFail();
    $admin->delete();

    expect(fn () => $this->seed(UsuariosDemostracionSeeder::class))
        ->toThrow(RuntimeException::class, 'ya está reservado');
    expect($admin->fresh()->trashed())->toBeTrue();
});

test('la ejecucion directa fuera de desarrollo se rechaza sin crear cuentas', function () {
    $this->seed(MenuSeeder::class);
    $entorno = app()['env'];
    app()['env'] = 'production';
    try {
        expect(fn () => (new UsuariosDemostracionSeeder)->run())
            ->toThrow(RuntimeException::class, 'solo pueden crearse');
        expect(Usuario::count())->toBe(0);
        (new DatabaseSeeder)->run();
        expect(Usuario::count())->toBe(0)->and(Rol::count())->toBe(2);
    } finally {
        app()['env'] = $entorno;
    }
});
