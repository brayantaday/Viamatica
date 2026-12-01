<?php

use App\Models\Persona;
use App\Models\Rol;
use App\Models\Usuario;
use Database\Seeders\MenuSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(MenuSeeder::class);
});

function administrador(): Usuario
{
    $administrador = Usuario::factory()->create();
    $rol = Rol::query()->firstOrCreate(
        ['nombre' => 'Administrador'],
        ['activo' => true]
    );
    $administrador->roles()->attach($rol);

    return $administrador;
}

test('las rutas de personas y usuarios requieren administrador', function () {
    $this->getJson('/api/personas')->assertUnauthorized();

    $usuario = Usuario::factory()->create();
    Sanctum::actingAs($usuario);

    $this->getJson('/api/personas')->assertForbidden();
});

test('un administrador puede crear listar actualizar y eliminar una persona sin usuario', function () {
    Sanctum::actingAs(administrador());

    $datos = [
        'nombres' => 'Ana Maria',
        'apellidos' => 'Perez Lopez',
        'identificacion' => '1203574901',
        'fecha_nacimiento' => '1990-04-15',
    ];

    $creacion = $this->postJson('/api/personas', $datos)->assertCreated();
    $id = $creacion->json('id');

    $this->getJson('/api/personas?buscar=1203574901')
        ->assertOk()
        ->assertJsonPath('data.0.identificacion', '1203574901');

    $this->patchJson("/api/personas/{$id}", ['nombres' => 'Ana Maria Actualizada'])
        ->assertOk()->assertJsonPath('nombres', 'Ana Maria Actualizada');

    $this->deleteJson("/api/personas/{$id}")->assertNoContent();
});

test('un administrador puede crear usuario con persona y correo generado sin exponer la contrasena', function () {
    Sanctum::actingAs(administrador());

    $respuesta = $this->postJson('/api/usuarios', [
        'usuario' => 'JuanUser123',
        'contrasena' => 'Password1!',
        'persona' => [
            'nombres' => 'Juan Alberto',
            'apellidos' => 'Piguave Loor',
            'identificacion' => '1203574901',
            'fecha_nacimiento' => '1990-04-15',
        ],
    ])->assertCreated()
        ->assertJsonPath('correo', 'jpiguavel@mail.com')
        ->assertJsonPath('persona.nombres', 'Juan Alberto')
        ->assertJsonPath('roles.0.nombre', 'Usuario')
        ->assertJsonMissingPath('contrasena');

    expect($respuesta->json('persona_id'))->not->toBeNull();
});

test('correo generado agrega sufijo cuando el correo base ya existe', function () {
    Sanctum::actingAs(administrador());

    $datos = [
        'usuario' => 'JuanUser123',
        'contrasena' => 'Password1!',
        'persona' => [
            'nombres' => 'Juan Alberto',
            'apellidos' => 'Piguave Loor',
            'fecha_nacimiento' => '1990-04-15',
        ],
    ];

    $this->postJson('/api/usuarios', [
        ...$datos,
        'persona' => [...$datos['persona'], 'identificacion' => '1203574901'],
    ])->assertCreated();

    $this->postJson('/api/usuarios', [
        ...$datos,
        'usuario' => 'JuanUser124',
        'persona' => [...$datos['persona'], 'identificacion' => '1203574902'],
    ])->assertCreated()->assertJsonPath('correo', 'jpiguavel1@mail.com');
});

test('un administrador puede gestionar usuarios vinculados a personas existentes', function () {
    Sanctum::actingAs(administrador());
    $persona = Persona::factory()->create();

    $creacion = $this->postJson('/api/usuarios', [
    'usuario' => 'UsuarioExistente1',
    'contrasena' => 'Password1!',
    'persona_id' => $persona->id,
    ])->assertCreated()
    ->assertJsonPath('persona_id', $persona->id);

    $usuarioId = $creacion->json('id');

    $this->getJson('/api/usuarios?estado=activo')
    ->assertOk()
    ->assertJsonPath('data.0.id', $usuarioId);

    $this->patchJson("/api/usuarios/{$usuarioId}", [
    'usuario' => 'UsuarioEditado1',
    'estado' => 'inactivo',
    ])->assertOk()
    ->assertJsonPath('usuario', 'UsuarioEditado1')
    ->assertJsonPath('estado', 'inactivo');

    $this->deleteJson("/api/usuarios/{$usuarioId}")->assertNoContent();
    $this->deleteJson("/api/personas/{$persona->id}")->assertNoContent();
});

test('no se puede eliminar persona asociada ni administrar otro administrador', function () {
    Sanctum::actingAs(administrador());
    $persona = Persona::factory()->create();
    $usuario = Usuario::factory()->create(['persona_id' => $persona->id]);
    $rol = Rol::query()->where('nombre', 'Administrador')->firstOrFail();
    $usuario->roles()->attach($rol);

    $this->deleteJson("/api/personas/{$persona->id}")->assertStatus(409);
    $this->getJson("/api/usuarios/{$usuario->id}")->assertForbidden();
    $this->deleteJson("/api/usuarios/{$usuario->id}")->assertForbidden();
});

test('la validacion impide identificacion invalida y usuario no alfanumerico', function () {
    Sanctum::actingAs(administrador());

    $this->postJson('/api/personas', [
        'nombres' => 'Prueba',
        'apellidos' => 'Prueba Dos',
        'identificacion' => '1111234567',
    ])->assertUnprocessable()->assertJsonValidationErrors('identificacion');

    $this->postJson('/api/usuarios', [
        'usuario' => 'usuario-invalido',
        'contrasena' => 'Password1!',
        'persona' => [
            'nombres' => 'Prueba',
            'apellidos' => 'Prueba Dos',
            'identificacion' => '1203574901',
        ],
    ])->assertUnprocessable()->assertJsonValidationErrors('usuario');
});
