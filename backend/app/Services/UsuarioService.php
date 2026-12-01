<?php

namespace App\Services;

use App\Models\Persona;
use App\Models\Rol;
use App\Models\Usuario;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class UsuarioService
{
    /**
     * Crea la persona y la cuenta dentro de una transacción.
     *
     * @param  array<string, mixed>  $datos
     */
    public function crear(array $datos): Usuario
    {
        for ($intento = 0; $intento < 10; $intento++) {
            $correoIntentado = null;

            try {
                return DB::transaction(function () use ($datos, &$correoIntentado): Usuario {
                    $rolUsuario = Rol::query()->where('nombre', 'Usuario')
                        ->where('activo', true)
                        ->first();

                    if (! $rolUsuario) {
                        throw new RuntimeException('El rol Usuario no existe o está inactivo. Ejecuta el seeder de menú y verifica su estado.');
                    }

                    if (isset($datos['persona_id'])) {
                        $persona = Persona::query()
                            ->lockForUpdate()
                            ->findOrFail($datos['persona_id']);
                    } else {
                        $persona = Persona::query()->create($datos['persona']);
                    }

                    $correoIntentado = $this->correoDisponible($persona);

                    $usuario = Usuario::query()->create([
                        'usuario' => $datos['usuario'],
                        'correo' => $correoIntentado,
                        'contrasena' => $datos['contrasena'],
                        'estado' => $datos['estado'] ?? 'activo',
                        'persona_id' => $persona->id,
                    ]);
                    $usuario->roles()->attach($rolUsuario);

                    return $usuario;
                });
            } catch (UniqueConstraintViolationException $exception) {
                if ($correoIntentado && Usuario::withTrashed()->where('correo', $correoIntentado)->exists()) {
                    continue;
                }

                if (Usuario::withTrashed()->where('usuario', $datos['usuario'])->exists()) {
                    throw ValidationException::withMessages([
                        'usuario' => 'El nombre de usuario ya está registrado.',
                    ]);
                }

                if (isset($datos['persona_id'])
                    && Usuario::withTrashed()->where('persona_id', $datos['persona_id'])->exists()) {
                    throw ValidationException::withMessages([
                        'persona_id' => 'La persona ya tiene un usuario asociado.',
                    ]);
                }

                $identificacion = $datos['persona']['identificacion'] ?? null;
                if ($identificacion && Persona::withTrashed()->where('identificacion', $identificacion)->exists()) {
                    throw ValidationException::withMessages([
                        'persona.identificacion' => 'La identificación ya está registrada.',
                    ]);
                }

                throw $exception;
            }
        }

        throw ValidationException::withMessages([
            'correo' => 'No fue posible generar un correo único. Intenta nuevamente.',
        ]);
    }

    private function correoDisponible(Persona $persona): string
    {
        $nombres = preg_split('/\s+/', trim($persona->nombres)) ?: [];
        $apellidos = preg_split('/\s+/', trim($persona->apellidos)) ?: [];
        $inicialNombre = mb_substr($nombres[0] ?? '', 0, 1);
        $primerApellido = $apellidos[0] ?? '';
        $inicialSegundoApellido = count($apellidos) > 1
            ? mb_substr($apellidos[array_key_last($apellidos)], 0, 1)
            : '';
        $base = mb_strtolower($inicialNombre.$primerApellido.$inicialSegundoApellido);
        $base = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $base) ?: $base;
        $base = preg_replace('/[^a-z0-9]/', '', $base) ?: 'usuario';

        $correo = $base.'@mail.com';
        $sufijo = 1;

        while (Usuario::withTrashed()->where('correo', $correo)->exists()) {
            $correo = $base.$sufijo.'@mail.com';
            $sufijo++;
        }

        return $correo;
    }
}
