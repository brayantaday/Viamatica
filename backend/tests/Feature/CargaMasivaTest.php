<?php

use App\Models\AuditoriaAccion;
use App\Models\Rol;
use App\Models\Usuario;
use Database\Seeders\MenuSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Laravel\Sanctum\Sanctum;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(MenuSeeder::class);
});

function administradorCarga(): Usuario
{
    $admin = Usuario::factory()->create();
    $admin->roles()->attach(Rol::query()->where('nombre', 'Administrador')->firstOrFail());

    return $admin;
}

function archivoCsv(string $contenido): UploadedFile
{
    return UploadedFile::fake()->createWithContent('usuarios.csv', $contenido);
}

test('requiere autenticacion y rol administrador', function () {
    $this->postJson('/api/carga-masiva')->assertUnauthorized();
    Sanctum::actingAs(Usuario::factory()->create());
    $this->postJson('/api/carga-masiva')->assertForbidden();
});

test('procesa filas validas, informa errores y omite reprocesamientos', function () {
    $admin = administradorCarga();
    Sanctum::actingAs($admin);
    $csv = "nombres,apellidos,identificacion,fecha_nacimiento,usuario,contrasena\n"
        ."Juan,Piguave Loor,1203574901,1990-01-01,JuanUser123,Clave123!\n"
        ."Ana,Perez Lopez,1203574902,,incorrecto,clave\n";
    $primera = $this->postJson('/api/carga-masiva', ['archivo' => archivoCsv($csv)]);
    $primera->assertOk()->assertJsonPath('creados', 1)->assertJsonPath('fallidos', 1)
        ->assertJsonPath('omitidos', 0)->assertJsonPath('filas.0.fila', 2)
        ->assertJsonPath('filas.1.fila', 3)->assertJsonPath('filas.1.estado', 'fallido')
        ->assertJsonMissing(['contrasena' => 'Clave123!']);
    $this->assertDatabaseHas('usuarios', ['usuario' => 'JuanUser123', 'correo' => 'jpiguavel@mail.com']);
    expect(AuditoriaAccion::query()->where('accion', 'creacion_usuario_carga_masiva')->count())->toBe(1);

    $this->postJson('/api/carga-masiva', ['archivo' => archivoCsv($csv)])
        ->assertOk()->assertJsonPath('creados', 0)->assertJsonPath('omitidos', 1)->assertJsonPath('fallidos', 1);
    expect(Usuario::query()->where('usuario', 'JuanUser123')->count())->toBe(1);
});

test('conflictos de identificacion y usuario se reportan y no se actualizan cuentas existentes', function () {
    Sanctum::actingAs(administradorCarga());
    $usuario = Usuario::factory()->create(['usuario' => 'Existe123']);
    $identificacion = $usuario->persona->identificacion;
    $csv = "nombres,apellidos,identificacion,fecha_nacimiento,usuario,contrasena\n"
        ."Ana,Perez Lopez,{$identificacion},,Distinto1,Clave123!\n"
        ."Juan,Piguave Loor,1203574901,,Existe123,Clave123!\n";
    $this->postJson('/api/carga-masiva', ['archivo' => archivoCsv($csv)])
        ->assertOk()->assertJsonPath('fallidos', 2)->assertJsonPath('creados', 0);
    expect($usuario->fresh()->usuario)->toBe('Existe123');
});

test('la carga rechaza registros eliminados en vez de omitirlos o recrearlos', function () {
    Sanctum::actingAs(administradorCarga());
    $usuario = Usuario::factory()->create(['usuario' => 'Eliminado123']);
    $identificacion = $usuario->persona->identificacion;
    $this->deleteJson("/api/usuarios/{$usuario->id}")->assertNoContent();
    $csv = "nombres,apellidos,identificacion,fecha_nacimiento,usuario,contrasena\n"
        ."Ana,Perez Lopez,{$identificacion},,Eliminado123,Clave123!\n";
    $this->postJson('/api/carga-masiva', ['archivo' => archivoCsv($csv)])
        ->assertOk()->assertJsonPath('creados', 0)->assertJsonPath('omitidos', 0)
        ->assertJsonPath('fallidos', 1)->assertJsonPath('filas.0.estado', 'fallido');
    $this->deleteJson("/api/personas/{$usuario->persona_id}")->assertNoContent();
    $this->postJson('/api/carga-masiva', ['archivo' => archivoCsv($csv)])
        ->assertOk()->assertJsonPath('creados', 0)->assertJsonPath('fallidos', 1);
    expect(Usuario::withTrashed()->where('usuario', 'Eliminado123')->count())->toBe(1);
});

test('rechaza encabezado incorrecto antes de crear cuentas', function () {
    Sanctum::actingAs(administradorCarga());
    $this->postJson('/api/carga-masiva', ['archivo' => archivoCsv("usuario,nombres\nTest1234,Juan\n")])
        ->assertUnprocessable()->assertJsonValidationErrors('archivo');
    expect(Usuario::count())->toBe(1);
});

test('acepta un archivo xlsx con texto en todas las columnas', function () {
    Sanctum::actingAs(administradorCarga());
    $libro = new Spreadsheet;
    $hoja = $libro->getActiveSheet();
    $hoja->fromArray([
        ['nombres', 'apellidos', 'identificacion', 'fecha_nacimiento', 'usuario', 'contrasena'],
        ['Maria', 'Perez Lopez', '1203574901', '1990-02-01', 'MariaUser123', 'Clave123!'],
    ], null, 'A1');
    $hoja->setCellValueExplicit('C2', '1203574901', DataType::TYPE_STRING);
    $ruta = tempnam(sys_get_temp_dir(), 'xlsx-test-');
    try {
        (new Xlsx($libro))->save($ruta);
        $archivo = new UploadedFile($ruta, 'usuarios.xlsx',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
        $this->postJson('/api/carga-masiva', ['archivo' => $archivo])
            ->assertOk()->assertJsonPath('creados', 1);
        $this->assertDatabaseHas('usuarios', ['usuario' => 'MariaUser123']);
    } finally {
        $libro->disconnectWorksheets();
        if (file_exists($ruta)) {
            unlink($ruta);
        }
    }
});

test('rechaza archivos con mas de 1000 filas antes de procesar ninguna', function () {
    Sanctum::actingAs(administradorCarga());
    $csv = "nombres,apellidos,identificacion,fecha_nacimiento,usuario,contrasena\n"
        .str_repeat("Juan,Piguave Loor,1203574901,,JuanUser123,Clave123!\n", 1001);
    $this->postJson('/api/carga-masiva', ['archivo' => archivoCsv($csv)])
        ->assertUnprocessable()->assertJsonValidationErrors('archivo');
    expect(Usuario::count())->toBe(1);
});

test('rechaza un xlsx que contiene formulas antes de procesar filas', function () {
    Sanctum::actingAs(administradorCarga());
    $libro = new Spreadsheet;
    $hoja = $libro->getActiveSheet();
    $hoja->fromArray([
        ['nombres', 'apellidos', 'identificacion', 'fecha_nacimiento', 'usuario', 'contrasena'],
        ['Maria', 'Perez Lopez', '1203574901', '', 'MariaUser123', 'Clave123!'],
    ], null, 'A1');
    $hoja->setCellValue('A2', '="Maria"');
    $ruta = tempnam(sys_get_temp_dir(), 'xlsx-test-');
    try {
        (new Xlsx($libro))->save($ruta);
        $archivo = new UploadedFile($ruta, 'usuarios.xlsx',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
        $this->postJson('/api/carga-masiva', ['archivo' => $archivo])
            ->assertUnprocessable()->assertJsonValidationErrors('archivo');
        expect(Usuario::count())->toBe(1);
    } finally {
        $libro->disconnectWorksheets();
        if (file_exists($ruta)) {
            unlink($ruta);
        }
    }
});

test('rechaza identificaciones numericas en xlsx para evitar perder ceros iniciales', function () {
    Sanctum::actingAs(administradorCarga());
    $libro = new Spreadsheet;
    $libro->getActiveSheet()->fromArray([
        ['nombres', 'apellidos', 'identificacion', 'fecha_nacimiento', 'usuario', 'contrasena'],
        ['Maria', 'Perez Lopez', 1203574901, '', 'MariaUser123', 'Clave123!'],
    ], null, 'A1');
    $ruta = tempnam(sys_get_temp_dir(), 'xlsx-test-');
    try {
        (new Xlsx($libro))->save($ruta);
        $archivo = new UploadedFile($ruta, 'usuarios.xlsx',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
        $this->postJson('/api/carga-masiva', ['archivo' => $archivo])
            ->assertUnprocessable()->assertJsonValidationErrors('archivo');
        expect(Usuario::count())->toBe(1);
    } finally {
        $libro->disconnectWorksheets();
        if (file_exists($ruta)) {
            unlink($ruta);
        }
    }
});

test('rechaza un csv que no esta codificado en utf-8', function () {
    Sanctum::actingAs(administradorCarga());
    $csv = "nombres,apellidos,identificacion,fecha_nacimiento,usuario,contrasena\n"
        ."Jos\xE9,Perez Lopez,1203574901,,JoseUser123,Clave123!\n";
    $this->postJson('/api/carga-masiva', ['archivo' => archivoCsv($csv)])
        ->assertUnprocessable()->assertJsonValidationErrors('archivo');
    expect(Usuario::count())->toBe(1);
});
