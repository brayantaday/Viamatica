<?php

use App\Models\EventoAutenticacion;
use App\Models\Persona;
use App\Models\Rol;
use App\Models\Sesion;
use App\Models\Usuario;
use App\Notifications\EnlaceRestablecimientoContrasena;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\PersonalAccessToken;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

function crearUsuarioParaAutenticacion(array $atributos = []): Usuario
{
    $persona = Persona::factory()->create();

    return Usuario::factory()->create([
        'usuario' => 'UsuarioPrueba123',
        'correo' => 'usuario.prueba@mail.com',
        'contrasena' => 'Password1!',
        'persona_id' => $persona->id,
        ...$atributos,
    ]);
}

test('permite iniciar sesion con nombre de usuario o correo y devuelve token y roles', function () {
    $usuario = crearUsuarioParaAutenticacion();

    $this->postJson('/api/auth/login', [
        'identificador' => $usuario->usuario,
        'contrasena' => 'Password1!',
    ])->assertOk()
        ->assertJsonPath('tipo_token', 'Bearer')
        ->assertJsonPath('usuario.id', $usuario->id)
        ->assertJsonMissingPath('usuario.contrasena')
        ->assertJsonStructure(['token', 'expira_en', 'usuario' => ['roles']]);

    $this->postJson('/api/auth/login', [
        'identificador' => $usuario->correo,
        'contrasena' => 'Password1!',
    ])->assertOk();

    expect($usuario->fresh()->intentos_fallidos)->toBe(0)
        ->and(Sesion::query()->where('usuario_id', $usuario->id)->whereNull('revocada_en')->count())->toBe(1)
        ->and(EventoAutenticacion::query()->where('tipo', 'inicio_sesion')->where('resultado', 'exitoso')->count())->toBe(2);
});

test('bloquea la cuenta al tercer intento fallido consecutivo', function () {
    $usuario = crearUsuarioParaAutenticacion();

    foreach ([1, 2] as $intento) {
        $this->postJson('/api/auth/login', [
            'identificador' => $usuario->usuario,
            'contrasena' => 'incorrecta',
        ])->assertUnprocessable();
    }

    $this->postJson('/api/auth/login', [
        'identificador' => $usuario->usuario,
        'contrasena' => 'incorrecta',
    ])->assertStatus(423);

    expect($usuario->fresh()->estado)->toBe('bloqueado')
        ->and($usuario->fresh()->intentos_fallidos)->toBe(3)
        ->and(EventoAutenticacion::query()->where('tipo', 'inicio_sesion')->count())->toBe(3)
        ->and(EventoAutenticacion::query()->where('resultado', 'bloqueado')->count())->toBe(1);
});

test('un administrador puede desbloquear la cuenta y reiniciar los intentos fallidos', function () {
    $usuario = crearUsuarioParaAutenticacion();

    foreach ([1, 2, 3] as $intento) {
        $this->postJson('/api/auth/login', [
            'identificador' => $usuario->usuario,
            'contrasena' => 'incorrecta',
        ]);
    }

    $administrador = crearUsuarioParaAutenticacion([
        'usuario' => 'Administrador123',
        'correo' => 'administrador@mail.com',
    ]);
    $rol = Rol::query()->create(['nombre' => 'Administrador']);
    $administrador->roles()->attach($rol);
    Sanctum::actingAs($administrador);

    $this->patchJson("/api/usuarios/{$usuario->id}", ['estado' => 'activo'])
        ->assertOk()
        ->assertJsonPath('estado', 'activo');

    expect($usuario->fresh()->intentos_fallidos)->toBe(0)
        ->and($usuario->fresh()->bloqueado_hasta)->toBeNull();
});

test('un inicio nuevo revoca la sesion anterior y el cierre invalida el token', function () {
    $usuario = crearUsuarioParaAutenticacion();
    $credenciales = [
        'identificador' => $usuario->correo,
        'contrasena' => 'Password1!',
    ];

    $primerToken = $this->postJson('/api/auth/login', $credenciales)->assertOk()->json('token');
    $segundoToken = $this->postJson('/api/auth/login', $credenciales)->assertOk()->json('token');

    $this->withToken($primerToken)->getJson('/api/auth/usuario')->assertUnauthorized();
    $this->withToken($segundoToken)->getJson('/api/auth/usuario')->assertOk();
    $this->withToken($segundoToken)->postJson('/api/auth/logout')->assertOk();
    $this->withToken($segundoToken)->getJson('/api/auth/usuario')->assertUnauthorized();

    expect(PersonalAccessToken::query()->where('tokenable_id', $usuario->id)->count())->toBe(0)
        ->and(Sesion::query()->where('usuario_id', $usuario->id)->whereNotNull('revocada_en')->count())->toBe(2)
        ->and(EventoAutenticacion::query()->where('tipo', 'cierre_sesion')->count())->toBe(1);
});

test('los tokens de acceso expiran según la vigencia configurada', function () {
    config(['auth.session_expiration_minutes' => 1]);
    $usuario = crearUsuarioParaAutenticacion();
    $token = $this->postJson('/api/auth/login', [
        'identificador' => $usuario->correo,
        'contrasena' => 'Password1!',
    ])->assertOk()->json('token');

    $this->travel(2)->minutes();

    $this->withToken($token)->getJson('/api/auth/usuario')->assertUnauthorized();
});

test('la recuperación usa un token de un solo uso, expira y revoca sesiones anteriores', function () {
    Notification::fake();
    $usuario = crearUsuarioParaAutenticacion();
    $tokenSesion = $this->postJson('/api/auth/login', [
        'identificador' => $usuario->correo,
        'contrasena' => 'Password1!',
    ])->assertOk()->json('token');

    $this->postJson('/api/auth/recuperar-contrasena', [
        'correo' => strtoupper($usuario->correo),
    ])->assertOk();

    $tokenRecuperacion = null;
    Notification::assertSentOnDemand(
        EnlaceRestablecimientoContrasena::class,
        function ($notificacion, $canales, $notificable) use (&$tokenRecuperacion, $usuario): bool {
            $mensaje = $notificacion->toMail((object) ['correo' => $usuario->correo]);
            parse_str((string) parse_url($mensaje->actionUrl, PHP_URL_QUERY), $parametros);
            $tokenRecuperacion = $parametros['token'] ?? null;

            return in_array('mail', $canales, true) && is_string($tokenRecuperacion);
        }
    );

    $datos = [
        'correo' => $usuario->correo,
        'token' => $tokenRecuperacion,
        'contrasena' => 'NuevaClave1!',
        'contrasena_confirmation' => 'NuevaClave1!',
    ];

    $this->postJson('/api/auth/restablecer-contrasena', $datos)->assertOk();
    $this->withToken($tokenSesion)->getJson('/api/auth/usuario')->assertUnauthorized();
    expect(Hash::check('NuevaClave1!', $usuario->fresh()->contrasena))->toBeTrue();

    $this->postJson('/api/auth/restablecer-contrasena', $datos)
        ->assertUnprocessable()
        ->assertJsonValidationErrors('token');
});

test('la solicitud de recuperacion no revela si el correo esta registrado', function () {
    $this->postJson('/api/auth/recuperar-contrasena', [
        'correo' => 'no-existe@mail.com',
    ])->assertOk()
        ->assertJsonPath('mensaje', 'Si el correo está asociado a una cuenta, recibirás instrucciones para restablecer la contraseña.');

    expect(EventoAutenticacion::query()
        ->where('tipo', 'recuperacion_solicitada')
        ->where('resultado', 'fallido')
        ->count())->toBe(1);
});

test('un token de recuperacion vencido no cambia la contrasena', function () {
    $usuario = crearUsuarioParaAutenticacion();
    $token = str_repeat('a', 64);

    DB::table('password_reset_tokens')->insert([
        'email' => $usuario->correo,
        'token' => Hash::make($token),
        'created_at' => now()->subMinutes(61),
    ]);

    $this->postJson('/api/auth/restablecer-contrasena', [
        'correo' => $usuario->correo,
        'token' => $token,
        'contrasena' => 'NuevaClave1!',
        'contrasena_confirmation' => 'NuevaClave1!',
    ])->assertUnprocessable()->assertJsonValidationErrors('token');

    expect(Hash::check('Password1!', $usuario->fresh()->contrasena))->toBeTrue();
});
