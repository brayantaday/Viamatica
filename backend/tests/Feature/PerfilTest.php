<?php

use App\Models\AuditoriaAccion;
use App\Models\Rol;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

function datosPerfil(Usuario $usuario): array
{
    return [
        'usuario' => $usuario->usuario,
        'nombres' => $usuario->persona->nombres,
        'apellidos' => $usuario->persona->apellidos,
        'fecha_nacimiento' => $usuario->persona->fecha_nacimiento?->format('Y-m-d'),
    ];
}

test('el perfil requiere autenticacion', function () {
    $this->getJson('/api/perfil')->assertUnauthorized();
    $this->putJson('/api/perfil', [])->assertUnauthorized();
});

test('usuarios y administradores pueden consultar y actualizar solo su propio perfil', function (string $nombreRol) {
    $usuario = Usuario::factory()->create();
    $otro = Usuario::factory()->create();
    $rol = Rol::query()->create(['nombre' => $nombreRol]);
    $usuario->roles()->attach($rol);
    Sanctum::actingAs($usuario);

    $this->getJson('/api/perfil')->assertOk()->assertJsonPath('id', $usuario->id)
        ->assertJsonMissingPath('contrasena');

    $this->putJson('/api/perfil', [
        'usuario' => 'NuevoUsuario123',
        'nombres' => 'Ana Maria',
        'apellidos' => 'Perez Lopez',
        'fecha_nacimiento' => '1995-03-10',
    ])->assertOk()->assertJsonPath('usuario', 'NuevoUsuario123')
        ->assertJsonPath('persona.nombres', 'Ana Maria')
        ->assertJsonMissingPath('contrasena');

    expect($otro->fresh()->usuario)->not->toBe('NuevoUsuario123');
    $auditoria = AuditoriaAccion::query()->where('accion', 'actualizacion_perfil')->sole();
    expect($auditoria->usuario_id)->toBe($usuario->id)
        ->and($auditoria->recurso_id)->toBe((string) $usuario->id)
        ->and($auditoria->cambios['campos'])->toContain('usuario', 'nombres', 'apellidos')
        ->and(json_encode($auditoria->cambios))->not->toContain('contrasena', 'token');
})->with(['Usuario', 'Administrador']);

test('rechaza campos protegidos e identificadores de otros usuarios', function () {
    $usuario = Usuario::factory()->create();
    $otro = Usuario::factory()->create();
    $antes = $otro->persona->nombres;
    Sanctum::actingAs($usuario);

    $this->putJson('/api/perfil', [
        ...datosPerfil($usuario),
        'id' => $otro->id,
        'correo' => 'otro@example.com',
        'identificacion' => '1234567890',
        'estado' => 'activo',
        'contrasena' => 'ClaveNueva1!',
    ])->assertUnprocessable()->assertJsonValidationErrors(['id', 'correo', 'identificacion', 'estado', 'contrasena']);

    expect($otro->fresh()->persona->nombres)->toBe($antes)
        ->and(AuditoriaAccion::count())->toBe(0);
    $this->patchJson("/api/usuarios/{$otro->id}", ['usuario' => 'Intento123'])->assertForbidden();
});

test('valida usuario unico, formato y fecha y permite conservar valores sin duplicar auditoria', function () {
    $usuario = Usuario::factory()->create();
    $otro = Usuario::factory()->create();
    Sanctum::actingAs($usuario);
    $datos = datosPerfil($usuario);

    $this->putJson('/api/perfil', [...$datos, 'usuario' => $otro->usuario])
        ->assertUnprocessable()->assertJsonValidationErrors('usuario');
    $this->putJson('/api/perfil', [...$datos, 'usuario' => 'minusculas'])
        ->assertUnprocessable()->assertJsonValidationErrors('usuario');
    $this->putJson('/api/perfil', [...$datos, 'fecha_nacimiento' => '2999-01-01'])
        ->assertUnprocessable()->assertJsonValidationErrors('fecha_nacimiento');
    $this->putJson('/api/perfil', $datos)->assertOk();
    expect(AuditoriaAccion::count())->toBe(0);
});
