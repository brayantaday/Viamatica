<?php

use App\Models\Opcion;
use App\Models\Rol;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

test('un usuario tiene persona y puede autenticarse con su contrasena encriptada', function () {
    $usuario = Usuario::factory()->create([
        'contrasena' => 'Password1!',
    ]);

    expect($usuario->persona)->not->toBeNull()
        ->and($usuario->getAuthPasswordName())->toBe('contrasena')
        ->and(Hash::check('Password1!', $usuario->contrasena))->toBeTrue()
        ->and(array_key_exists('contrasena', $usuario->toArray()))->toBeFalse();
});

test('roles y opciones se relacionan para construir permisos y menu', function () {
    $usuario = Usuario::factory()->create();
    $rol = Rol::create([
        'nombre' => 'Administrador',
        'descripcion' => 'Administracion del sistema',
    ]);
    $opcion = Opcion::create([
        'nombre' => 'Usuarios',
        'ruta' => '/usuarios',
    ]);

    $usuario->roles()->attach($rol);
    $rol->opciones()->attach($opcion);

    expect($usuario->fresh()->roles)->toHaveCount(1)
        ->and($rol->fresh()->opciones)->toHaveCount(1)
        ->and($opcion->fresh()->roles)->toHaveCount(1);
});
