<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class ActualizarPerfilRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'usuario' => [
                'required', 'string', 'min:8', 'max:20',
                'regex:/^(?=.*[A-Z])(?=.*[0-9])[A-Za-z0-9]+$/',
                Rule::unique('usuarios', 'usuario')->ignore($this->user()->id),
            ],
            'nombres' => ['required', 'string', 'max:60'],
            'apellidos' => ['required', 'string', 'max:60'],
            'fecha_nacimiento' => ['present', 'nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $permitidos = ['usuario', 'nombres', 'apellidos', 'fecha_nacimiento'];
            foreach (array_diff(array_keys($this->all()), $permitidos) as $campo) {
                $validator->errors()->add($campo, 'Este campo no se puede modificar desde el perfil.');
            }
        });
    }

    public function messages(): array
    {
        return [
            'usuario.regex' => 'El usuario debe ser alfanumérico e incluir al menos una mayúscula y un número.',
            'usuario.unique' => 'El nombre de usuario ya está registrado.',
        ];
    }
}
