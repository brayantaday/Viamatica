<?php

namespace Database\Seeders;

use App\Models\Persona;
use App\Models\Rol;
use App\Models\Usuario;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class UsuariosDemostracionSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('Las cuentas de demostración solo pueden crearse en los entornos local y testing.');
        }

        $mensajes = DB::transaction(function (): array {
            $mensajes = [];
            foreach ([
                [
                    'nombres' => 'Admin',
                    'apellidos' => 'Demo Prueba',
                    'identificacion' => '9182736401',
                    'usuario' => 'AdminDemo1',
                    'correo' => 'admin.demo@example.test',
                    'contrasena' => 'DemoAdmin123!',
                    'rol' => 'Administrador',
                ],
                [
                    'nombres' => 'Usuario',
                    'apellidos' => 'Demo Prueba',
                    'identificacion' => '9182736402',
                    'usuario' => 'UsuarioDemo1',
                    'correo' => 'usuario.demo@example.test',
                    'contrasena' => 'DemoUsuario123!',
                    'rol' => 'Usuario',
                ],
            ] as $datos) {
                $rol = Rol::query()->where('nombre', $datos['rol'])->where('activo', true)->first();
                if (! $rol) {
                    throw new RuntimeException("El rol {$datos['rol']} no existe o está inactivo. Ejecuta MenuSeeder y verifica su estado.");
                }

                $persona = Persona::withTrashed()->where('identificacion', $datos['identificacion'])->first();
                $porUsuario = Usuario::withTrashed()->where('usuario', $datos['usuario'])->first();
                $porCorreo = Usuario::withTrashed()->where('correo', $datos['correo'])->first();

                if ($persona || $porUsuario || $porCorreo) {
                    if ($persona && ! $persona->trashed() && $porUsuario && ! $porUsuario->trashed()
                        && $porCorreo && $porUsuario->id === $porCorreo->id
                        && $porUsuario->persona_id === $persona->id) {
                        $mensajes[] = ['existente', $datos['usuario']];

                        continue;
                    }

                    throw new RuntimeException("No se creó {$datos['usuario']}: su identificación, usuario o correo ya está reservado por otro registro.");
                }

                $persona = Persona::query()->create([
                    'nombres' => $datos['nombres'],
                    'apellidos' => $datos['apellidos'],
                    'identificacion' => $datos['identificacion'],
                ]);
                $usuario = Usuario::query()->create([
                    'persona_id' => $persona->id,
                    'usuario' => $datos['usuario'],
                    'correo' => $datos['correo'],
                    'contrasena' => $datos['contrasena'],
                    'estado' => 'activo',
                ]);
                $usuario->roles()->attach($rol);
                $mensajes[] = ['creada', $datos['usuario']];
            }

            return $mensajes;
        });

        foreach ($mensajes as [$estado, $nombre]) {
            if ($estado === 'existente') {
                $this->command?->warn("La cuenta {$nombre} ya existe; no se modificaron sus datos, contraseña ni roles.");
            } else {
                $this->command?->info("Cuenta de demostración creada: {$nombre}.");
            }
        }
    }
}
