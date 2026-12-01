<?php

namespace App\Services;

use App\Http\Requests\UsuarioCrearRequest;
use App\Models\AuditoriaAccion;
use App\Models\Persona;
use App\Models\Usuario;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Reader\Exception as LecturaException;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;
use ZipArchive;

class CargaMasivaService
{
    public const COLUMNAS = ['nombres', 'apellidos', 'identificacion', 'fecha_nacimiento', 'usuario', 'contrasena'];

    private const MAX_FILAS = 1000;

    public function __construct(private readonly UsuarioService $usuarios) {}

    public function procesar(UploadedFile $archivo, Request $request): array
    {
        $filas = strtolower($archivo->getClientOriginalExtension()) === 'csv'
            ? $this->leerCsv($archivo)
            : $this->leerXlsx($archivo);

        $resultado = ['creados' => 0, 'omitidos' => 0, 'fallidos' => 0, 'filas' => []];
        foreach ($filas as $numero => $valores) {
            if (count($valores) !== count(self::COLUMNAS)) {
                $this->agregarResultado($resultado, $numero, 'fallido', ['La fila debe tener exactamente seis columnas.']);

                continue;
            }

            $fila = array_combine(self::COLUMNAS, $valores);
            $datos = [
                'usuario' => trim($fila['usuario']),
                'contrasena' => $fila['contrasena'],
                'persona' => [
                    'nombres' => trim($fila['nombres']),
                    'apellidos' => trim($fila['apellidos']),
                    'identificacion' => trim($fila['identificacion']),
                    'fecha_nacimiento' => trim($fila['fecha_nacimiento']) ?: null,
                ],
            ];
            $duplicado = $this->clasificarDuplicado($datos);
            if ($duplicado !== null) {
                $this->agregarResultado($resultado, $numero, $duplicado, [
                    $duplicado === 'omitido'
                        ? 'La identificación y el usuario ya corresponden a una cuenta existente.'
                        : 'La identificación o el usuario ya están registrados en otra cuenta.',
                ]);

                continue;
            }

            $reglas = (new UsuarioCrearRequest)->rules();
            $reglas['persona.fecha_nacimiento'] = ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'];
            $validacion = Validator::make($datos, $reglas, (new UsuarioCrearRequest)->messages());
            if ($validacion->fails()) {
                $this->agregarResultado($resultado, $numero, 'fallido', $validacion->errors()->all());

                continue;
            }

            try {
                DB::transaction(function () use ($datos, $request): void {
                    $usuario = $this->usuarios->crear($datos);
                    AuditoriaAccion::query()->create([
                        'usuario_id' => $request->user()->id,
                        'accion' => 'creacion_usuario_carga_masiva',
                        'recurso' => 'usuario',
                        'recurso_id' => (string) $usuario->id,
                        'ip' => $request->ip(),
                        'agente_usuario' => $request->userAgent(),
                    ]);
                });
                $this->agregarResultado($resultado, $numero, 'creado', []);
            } catch (ValidationException $exception) {
                $duplicado = $this->clasificarDuplicado($datos);
                $this->agregarResultado($resultado, $numero, $duplicado ?? 'fallido',
                    $duplicado === 'omitido' ? ['La cuenta ya existe.'] : $exception->validator->errors()->all());
            }
        }

        return $resultado;
    }

    private function clasificarDuplicado(array $datos): ?string
    {
        $persona = Persona::query()->where('identificacion', $datos['persona']['identificacion'])
            ->with('usuario:id,usuario,persona_id')->first();
        $usuario = Usuario::query()->where('usuario', $datos['usuario'])->first(['id', 'usuario', 'persona_id']);

        if ($persona?->usuario && $usuario && $persona->usuario->id === $usuario->id) {
            return 'omitido';
        }

        return $persona || $usuario ? 'fallido' : null;
    }

    private function agregarResultado(array &$resultado, int $fila, string $estado, array $errores): void
    {
        $resultado[match ($estado) {
            'creado' => 'creados',
            'omitido' => 'omitidos',
            'fallido' => 'fallidos',
        }]++;
        $resultado['filas'][] = ['fila' => $fila, 'estado' => $estado, 'mensajes' => $errores];
    }

    private function leerCsv(UploadedFile $archivo): array
    {
        $gestor = fopen($archivo->getRealPath(), 'rb');
        if ($gestor === false) {
            throw ValidationException::withMessages(['archivo' => 'No se pudo leer el archivo CSV.']);
        }

        try {
            $encabezado = fgetcsv($gestor, 0, ',', '"', '');
            if ($encabezado !== false && isset($encabezado[0])) {
                $encabezado[0] = preg_replace('/^\xEF\xBB\xBF/', '', $encabezado[0]);
            }
            $this->validarEncabezado($encabezado);
            $filas = [];
            $numero = 1;
            while (($fila = fgetcsv($gestor, 0, ',', '"', '')) !== false) {
                $numero++;
                if ($numero > self::MAX_FILAS + 1) {
                    throw ValidationException::withMessages(['archivo' => 'El archivo no puede superar 1000 filas de datos.']);
                }
                if ($fila === [null]) {
                    continue;
                }
                $filas[$numero] = array_map(fn ($valor) => (string) $valor, $fila);
                foreach ($filas[$numero] as $valor) {
                    if (! mb_check_encoding($valor, 'UTF-8')) {
                        throw ValidationException::withMessages(['archivo' => 'El CSV debe estar codificado en UTF-8.']);
                    }
                }
            }

            return $filas;
        } finally {
            fclose($gestor);
        }
    }

    private function leerXlsx(UploadedFile $archivo): array
    {
        $zip = new ZipArchive;
        if ($zip->open($archivo->getRealPath()) !== true) {
            throw ValidationException::withMessages(['archivo' => 'El archivo XLSX no es válido.']);
        }
        try {
            $tamano = 0;
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $entrada = $zip->statIndex($i);
                if ($entrada === false) {
                    throw ValidationException::withMessages(['archivo' => 'No se pudo leer el contenido del XLSX.']);
                }
                $tamano += $entrada['size'];
                if ($tamano > 20 * 1024 * 1024) {
                    throw ValidationException::withMessages(['archivo' => 'El contenido descomprimido excede 20 MB.']);
                }
            }
        } finally {
            $zip->close();
        }

        try {
            $lector = new Xlsx;
            $info = $lector->listWorksheetInfo($archivo->getRealPath());
            if (count($info) !== 1 || $info[0]['totalRows'] > self::MAX_FILAS + 1 || $info[0]['totalColumns'] > 6) {
                throw ValidationException::withMessages(['archivo' => 'El XLSX debe tener una hoja, hasta 1000 filas y seis columnas.']);
            }
            $lector->setReadDataOnly(true);
            $libro = $lector->load($archivo->getRealPath());
        } catch (LecturaException $exception) {
            throw ValidationException::withMessages(['archivo' => 'No se pudo leer el archivo XLSX.']);
        }

        try {
            $hoja = $libro->getSheet(0);
            $filas = [];
            for ($numero = 1; $numero <= $info[0]['totalRows']; $numero++) {
                $valores = [];
                foreach (range('A', 'F') as $columna) {
                    $celda = $hoja->getCell($columna.$numero);
                    if ($celda->getDataType() === DataType::TYPE_FORMULA) {
                        throw ValidationException::withMessages(['archivo' => 'El XLSX no debe contener fórmulas.']);
                    }
                    if ($numero > 1 && $columna === 'C' && $celda->getDataType() === DataType::TYPE_NUMERIC) {
                        throw ValidationException::withMessages(['archivo' => "La identificación de la fila {$numero} debe ser texto para conservar los ceros iniciales."]);
                    }
                    $valores[] = (string) ($celda->getValue() ?? '');
                }
                if ($numero === 1) {
                    $this->validarEncabezado($valores);
                } elseif (count(array_filter($valores, fn ($valor) => $valor !== '')) > 0) {
                    $filas[$numero] = $valores;
                }
            }

            return $filas;
        } finally {
            $libro->disconnectWorksheets();
        }
    }

    private function validarEncabezado(array|false $encabezado): void
    {
        if ($encabezado !== self::COLUMNAS) {
            throw ValidationException::withMessages([
                'archivo' => 'El encabezado debe ser: '.implode(', ', self::COLUMNAS).'.',
            ]);
        }
    }
}
