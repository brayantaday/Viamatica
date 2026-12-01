<?php

namespace Database\Seeders;

use App\Models\Opcion;
use App\Models\Rol;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class MenuSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function (): void {
            $administrador = Rol::query()->firstOrCreate(
                ['nombre' => 'Administrador'],
                ['descripcion' => 'Administración del sistema', 'activo' => true],
            );
            $usuario = Rol::query()->firstOrCreate(
                ['nombre' => 'Usuario'],
                ['descripcion' => 'Usuario del sistema', 'activo' => true],
            );

            $opciones = [
                ['Inicio', '/', 10, true],
                ['Mi perfil', '/mi-perfil', 20, true],
                ['Dashboard', '/dashboard', 30, false],
                ['Usuarios', '/usuarios', 40, false],
                ['Carga masiva', '/carga-masiva', 50, false],
            ];

            foreach ($opciones as [$nombre, $ruta, $orden, $paraTodos]) {
                $opcion = Opcion::query()->firstOrCreate(
                    ['ruta' => $ruta],
                    ['nombre' => $nombre, 'orden' => $orden, 'activa' => true],
                );

                $administrador->opciones()->syncWithoutDetaching([$opcion->id]);
                if ($paraTodos) {
                    $usuario->opciones()->syncWithoutDetaching([$opcion->id]);
                }
            }
        });
    }
}
