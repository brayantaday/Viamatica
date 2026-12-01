<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\IniciarSesionRequest;
use App\Http\Requests\RestablecerContrasenaRequest;
use App\Http\Requests\SolicitarRecuperacionRequest;
use App\Models\EventoAutenticacion;
use App\Models\Sesion;
use App\Models\Usuario;
use App\Notifications\EnlaceRestablecimientoContrasena;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

class AutenticacionController extends Controller
{
    private const INTENTOS_MAXIMOS = 3;

    private const VIGENCIA_RECUPERACION_MINUTOS = 60;

    public function iniciarSesion(IniciarSesionRequest $request): JsonResponse
    {
        $datos = $request->validated();
        $identificador = trim($datos['identificador']);
        $correo = mb_strtolower($identificador);

        $resultado = DB::transaction(function () use ($identificador, $correo, $datos, $request): array {
            $usuario = Usuario::query()
                ->where('correo', $correo)
                ->orWhere('usuario', $identificador)
                ->lockForUpdate()
                ->first();

            if (! $usuario) {
                $this->registrarEvento(
                    null,
                    $identificador,
                    'inicio_sesion',
                    'fallido',
                    $request
                );

                return ['tipo' => 'credenciales_invalidas'];
            }

            if ($usuario->estado !== 'activo'
                || ($usuario->bloqueado_hasta && $usuario->bloqueado_hasta->isFuture())) {
                $this->registrarEvento(
                    $usuario,
                    $identificador,
                    'inicio_sesion',
                    'bloqueado',
                    $request
                );

                return ['tipo' => 'cuenta_bloqueada'];
            }

            if (! Hash::check($datos['contrasena'], $usuario->contrasena)) {
                $usuario->intentos_fallidos++;
                $bloqueado = $usuario->intentos_fallidos >= self::INTENTOS_MAXIMOS;

                if ($bloqueado) {
                    $usuario->estado = 'bloqueado';
                    $usuario->bloqueado_hasta = null;
                }

                $usuario->save();
                $this->registrarEvento(
                    $usuario,
                    $identificador,
                    'inicio_sesion',
                    $bloqueado ? 'bloqueado' : 'fallido',
                    $request
                );

                return ['tipo' => $bloqueado ? 'cuenta_bloqueada' : 'credenciales_invalidas'];
            }

            $usuario->forceFill([
                'intentos_fallidos' => 0,
                'bloqueado_hasta' => null,
                'ultimo_acceso' => now(),
            ])->save();

            $ahora = now();
            $usuario->tokens()->delete();
            Sesion::query()
                ->where('usuario_id', $usuario->id)
                ->whereNull('revocada_en')
                ->update(['revocada_en' => $ahora]);

            $expiraEn = $ahora->copy()->addMinutes(
                (int) config('auth.session_expiration_minutes', 480)
            );
            $tokenCreado = $usuario->createToken('sesion-api', ['*'], $expiraEn);
            $tokenEnClaro = $tokenCreado->plainTextToken;

            Sesion::query()->create([
                'usuario_id' => $usuario->id,
                'token_hash' => hash('sha256', $tokenEnClaro),
                'ip' => $request->ip(),
                'agente_usuario' => $request->userAgent(),
                'ultima_actividad' => $ahora,
                'expira_en' => $expiraEn,
            ]);

            $this->registrarEvento(
                $usuario,
                $identificador,
                'inicio_sesion',
                'exitoso',
                $request
            );

            return [
                'tipo' => 'exitoso',
                'usuario' => $usuario->load(['persona', 'roles:id,nombre']),
                'token' => $tokenEnClaro,
                'expira_en' => $expiraEn,
            ];
        });

        if ($resultado['tipo'] === 'cuenta_bloqueada') {
            return response()->json([
                'mensaje' => 'La cuenta está bloqueada. Contacta a un administrador.',
            ], Response::HTTP_LOCKED);
        }

        if ($resultado['tipo'] !== 'exitoso') {
            throw ValidationException::withMessages([
                'identificador' => 'Las credenciales proporcionadas no son válidas.',
            ]);
        }

        return response()->json([
            'token' => $resultado['token'],
            'tipo_token' => 'Bearer',
            'expira_en' => $resultado['expira_en']->toISOString(),
            'usuario' => $resultado['usuario'],
        ]);
    }

    public function cerrarSesion(Request $request): JsonResponse
    {
        $usuario = $request->user();
        $token = $usuario->currentAccessToken();
        $tokenEnClaro = $request->bearerToken();

        DB::transaction(function () use ($usuario, $token, $tokenEnClaro, $request): void {
            if ($token instanceof PersonalAccessToken) {
                $token->delete();
            }

            if ($tokenEnClaro) {
                Sesion::query()
                    ->where('usuario_id', $usuario->id)
                    ->where('token_hash', hash('sha256', $tokenEnClaro))
                    ->whereNull('revocada_en')
                    ->update(['revocada_en' => now()]);
            }

            $this->registrarEvento(
                $usuario,
                $usuario->correo,
                'cierre_sesion',
                'exitoso',
                $request
            );
        });

        return response()->json(['mensaje' => 'Sesión cerrada correctamente.']);
    }

    public function usuarioActual(Request $request): JsonResponse
    {
        return response()->json(
            $request->user()->load(['persona', 'roles:id,nombre'])
        );
    }

    public function solicitarRecuperacion(SolicitarRecuperacionRequest $request): JsonResponse
    {
        $correo = mb_strtolower($request->validated('correo'));
        $usuario = Usuario::query()->where('correo', $correo)->first();

        if ($usuario) {
            $registro = DB::table('password_reset_tokens')->where('email', $correo)->first();
            $puedeSolicitar = ! $registro
                || ! $registro->created_at
                || now()->diffInSeconds($registro->created_at) >= 60;

            if ($puedeSolicitar) {
                $token = Str::random(64);

                DB::table('password_reset_tokens')->updateOrInsert(
                    ['email' => $correo],
                    [
                        'token' => Hash::make($token),
                        'created_at' => now(),
                    ]
                );

                Notification::route('mail', $usuario->correo)
                    ->notify(new EnlaceRestablecimientoContrasena($token));
            }

            $this->registrarEvento(
                $usuario,
                $correo,
                'recuperacion_solicitada',
                'exitoso',
                $request
            );
        } else {
            $this->registrarEvento(
                null,
                $correo,
                'recuperacion_solicitada',
                'fallido',
                $request
            );
        }

        return response()->json([
            'mensaje' => 'Si el correo está asociado a una cuenta, recibirás instrucciones para restablecer la contraseña.',
        ]);
    }

    public function restablecerContrasena(RestablecerContrasenaRequest $request): JsonResponse
    {
        $datos = $request->validated();
        $correo = mb_strtolower($datos['correo']);
        DB::transaction(function () use ($datos, $correo, $request): void {
            $registro = DB::table('password_reset_tokens')
                ->where('email', $correo)
                ->lockForUpdate()
                ->first();

            if (! $registro
                || ! $registro->created_at
                || Carbon::parse($registro->created_at)
                    ->addMinutes(self::VIGENCIA_RECUPERACION_MINUTOS)
                    ->isPast()
                || ! Hash::check($datos['token'], $registro->token)) {
                throw ValidationException::withMessages([
                    'token' => 'El token de recuperación es inválido o expiró.',
                ]);
            }

            $usuario = Usuario::query()
                ->where('correo', $correo)
                ->lockForUpdate()
                ->first();

            if (! $usuario) {
                throw ValidationException::withMessages([
                    'token' => 'El token de recuperación es inválido o expiró.',
                ]);
            }

            $usuario->forceFill([
                'contrasena' => $datos['contrasena'],
            ])->save();
            $usuario->tokens()->delete();
            Sesion::query()
                ->where('usuario_id', $usuario->id)
                ->whereNull('revocada_en')
                ->update(['revocada_en' => now()]);
            DB::table('password_reset_tokens')->where('email', $correo)->delete();

            $this->registrarEvento(
                $usuario,
                $correo,
                'contrasena_restablecida',
                'exitoso',
                $request
            );
        });

        return response()->json(['mensaje' => 'La contraseña se restableció correctamente.']);
    }

    private function registrarEvento(
        ?Usuario $usuario,
        ?string $correo,
        string $tipo,
        string $resultado,
        Request $request
    ): void {
        EventoAutenticacion::query()->create([
            'usuario_id' => $usuario?->id,
            'correo_intentado' => $correo,
            'tipo' => $tipo,
            'resultado' => $resultado,
            'ip' => $request->ip(),
            'agente_usuario' => $request->userAgent(),
        ]);
    }
}
