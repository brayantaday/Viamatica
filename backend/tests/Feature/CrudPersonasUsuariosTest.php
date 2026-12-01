<?php

use App\Models\AuditoriaAccion;
use App\Models\Persona;
use App\Models\Rol;
use App\Models\Sesion;
use App\Models\Usuario;
use Database\Seeders\MenuSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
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
    $this->assertSoftDeleted('personas', ['id' => $id]);
    $this->getJson("/api/personas/{$id}")->assertNotFound();
    $this->getJson('/api/personas?buscar=1203574901')->assertOk()->assertJsonCount(0, 'data');
    $this->assertDatabaseHas('auditorias_acciones', ['accion' => 'eliminacion_persona', 'recurso_id' => (string) $id]);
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
    $this->assertSoftDeleted('usuarios', ['id' => $usuarioId]);
    $this->getJson("/api/usuarios/{$usuarioId}")->assertNotFound();
    $this->getJson("/api/personas/{$persona->id}")->assertOk()
        ->assertJsonPath('usuario.id', $usuarioId)->assertJsonPath('usuario.usuario', 'UsuarioEditado1');
    $this->deleteJson("/api/personas/{$persona->id}")->assertNoContent();
});

test('eliminar un usuario conserva su historial y revoca sus sesiones y recuperacion', function () {
    $admin = administrador();
    $usuario = Usuario::factory()->create(['contrasena' => 'Password1!']);
    $token = $this->postJson('/api/auth/login', [
        'identificador' => $usuario->usuario, 'contrasena' => 'Password1!',
    ])->assertOk()->json('token');
    DB::table('password_reset_tokens')->insert([
        'email' => $usuario->correo, 'token' => Hash::make('token-prueba'), 'created_at' => now(),
    ]);

    Sanctum::actingAs($admin);
    $this->deleteJson("/api/usuarios/{$usuario->id}")->assertNoContent();
    $this->assertSoftDeleted('usuarios', ['id' => $usuario->id]);
    $this->assertDatabaseHas('personas', ['id' => $usuario->persona_id, 'deleted_at' => null]);
    $this->assertDatabaseHas('auditorias_acciones', [
        'usuario_id' => $admin->id, 'accion' => 'eliminacion_usuario', 'recurso_id' => (string) $usuario->id,
    ]);
    $this->assertDatabaseMissing('password_reset_tokens', ['email' => $usuario->correo]);
    expect($usuario->tokens()->count())->toBe(0)
        ->and(Sesion::query()->where('usuario_id', $usuario->id)->whereNotNull('revocada_en')->count())->toBe(1);
    $this->getJson('/api/usuarios?buscar='.$usuario->usuario)->assertOk()->assertJsonCount(0, 'data');
    $this->getJson('/api/dashboard')->assertOk()->assertJsonPath('cuentas.total', 1)->assertJsonPath('sesiones.vigentes', 0);

    app('auth')->forgetGuards();
    $this->withToken($token)->getJson('/api/auth/usuario')->assertUnauthorized();
    $this->postJson('/api/auth/login', [
        'identificador' => $usuario->usuario, 'contrasena' => 'Password1!',
    ])->assertUnprocessable();
});

test('los datos de registros eliminados permanecen reservados', function () {
    Sanctum::actingAs(administrador());
    $usuario = Usuario::factory()->create(['usuario' => 'Reservado123']);
    $persona = $usuario->persona;
    $this->deleteJson("/api/usuarios/{$usuario->id}")->assertNoContent();

    $this->postJson('/api/usuarios', [
        'usuario' => 'Reservado123', 'contrasena' => 'Password1!',
        'persona' => ['nombres' => 'Ana', 'apellidos' => 'Perez Lopez', 'identificacion' => '1203574901'],
    ])->assertUnprocessable()->assertJsonValidationErrors('usuario');
    $this->postJson('/api/usuarios', [
        'usuario' => 'OtroUsuario123', 'contrasena' => 'Password1!', 'persona_id' => $persona->id,
    ])->assertUnprocessable()->assertJsonValidationErrors('persona_id');

    $this->deleteJson("/api/personas/{$persona->id}")->assertNoContent();
    $this->postJson('/api/personas', [
        'nombres' => 'Ana', 'apellidos' => 'Perez Lopez', 'identificacion' => $persona->identificacion,
    ])->assertUnprocessable()->assertJsonValidationErrors('identificacion');
    $this->postJson('/api/usuarios', [
        'usuario' => 'OtroUsuario123', 'contrasena' => 'Password1!', 'persona_id' => $persona->id,
    ])->assertUnprocessable()->assertJsonValidationErrors('persona_id');
    $otraCuenta = Usuario::factory()->create();
    $this->patchJson("/api/usuarios/{$otraCuenta->id}", ['persona_id' => $persona->id])
        ->assertUnprocessable()->assertJsonValidationErrors('persona_id');
});

test('si falla la auditoria se revierte la eliminacion y la revocacion', function () {
    Sanctum::actingAs(administrador());
    $usuario = Usuario::factory()->create();
    $token = $usuario->createToken('prueba');
    Sesion::query()->create([
        'usuario_id' => $usuario->id,
        'token_hash' => hash('sha256', $token->plainTextToken),
        'expira_en' => now()->addHour(),
    ]);

    AuditoriaAccion::creating(function (): void {
        throw new RuntimeException('Fallo de auditoría de prueba.');
    });
    try {
        $this->deleteJson("/api/usuarios/{$usuario->id}")->assertInternalServerError();
        $this->assertDatabaseHas('usuarios', ['id' => $usuario->id, 'deleted_at' => null]);
        expect($usuario->tokens()->count())->toBe(1)
            ->and(Sesion::query()->where('usuario_id', $usuario->id)->whereNull('revocada_en')->count())->toBe(1);
    } finally {
        AuditoriaAccion::flushEventListeners();
    }
});

test('el correo generado no reutiliza el de un usuario eliminado', function () {
    Sanctum::actingAs(administrador());
    $datos = [
        'usuario' => 'JuanUser123', 'contrasena' => 'Password1!',
        'persona' => ['nombres' => 'Juan', 'apellidos' => 'Piguave Loor', 'identificacion' => '1203574901'],
    ];
    $id = $this->postJson('/api/usuarios', $datos)->assertCreated()->json('id');
    $this->deleteJson("/api/usuarios/{$id}")->assertNoContent();
    $datos['usuario'] = 'JuanUser124';
    $datos['persona']['identificacion'] = '1203574902';
    $this->postJson('/api/usuarios', $datos)->assertCreated()->assertJsonPath('correo', 'jpiguavel1@mail.com');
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
