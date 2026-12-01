<?php

namespace App\Http\Requests;

use App\Models\Usuario;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UsuarioActualizarRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $usuario = $this->route('usuario');
        $usuarioId = is_object($usuario) ? $usuario->id : $usuario;
        $personaId = $usuario instanceof Usuario ? $usuario->persona_id : null;

        return [
            'usuario' => [
                'sometimes',
                'required',
                'string',
                'min:8',
                'max:20',
                'regex:/^(?=.*[A-Z])(?=.*[0-9])[A-Za-z0-9]+$/',
                Rule::unique('usuarios', 'usuario')->ignore($usuarioId),
            ],
            'contrasena' => [
                'sometimes',
                'required',
                'string',
                'min:8',
                'regex:/[A-Z]/',
                'regex:/[^A-Za-z0-9\s]/',
                'not_regex:/\s/',
            ],
            'estado' => ['sometimes', Rule::in(['activo', 'inactivo'])],
            'persona_id' => [
                'sometimes',
                'required',
                'integer',
                Rule::exists('personas', 'id')->whereNull('deleted_at'),
                Rule::unique('usuarios', 'persona_id')->ignore($usuarioId),
                'prohibits:persona',
            ],
            'persona' => ['sometimes', 'required', 'array', 'prohibits:persona_id'],
            'persona.nombres' => ['required_with:persona', 'string', 'max:60'],
            'persona.apellidos' => ['required_with:persona', 'string', 'max:60'],
            'persona.identificacion' => [
                'required_with:persona',
                'string',
                'regex:/^(?!.*(\d)\1{3})\d{10}$/',
                Rule::unique('personas', 'identificacion')->ignore($personaId),
            ],
            'persona.fecha_nacimiento' => ['nullable', 'date', 'before_or_equal:today'],
        ];
    }

    public function messages(): array
    {
        return [
            'usuario.regex' => 'El usuario debe ser alfanumérico e incluir al menos una mayúscula y un número.',
            'contrasena.regex' => 'La contraseña debe incluir al menos una mayúscula y un signo, sin espacios.',
            'persona.identificacion.regex' => 'La identificación debe tener 10 dígitos y no puede contener cuatro dígitos iguales consecutivos.',
            'persona.identificacion.unique' => 'La identificación ya está registrada.',
        ];
    }
}
