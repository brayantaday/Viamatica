<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PersonaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $persona = $this->route('persona');
        $personaId = is_object($persona) ? $persona->id : $persona;
        $requerido = $this->isMethod('PATCH') ? 'sometimes' : 'required';

        return [
            'nombres' => [$requerido, 'string', 'max:60'],
            'apellidos' => [$requerido, 'string', 'max:60'],
            'identificacion' => [
                $requerido,
                'string',
                'regex:/^(?!.*(\d)\1{3})\d{10}$/',
                Rule::unique('personas', 'identificacion')->ignore($personaId),
            ],
            'fecha_nacimiento' => ['nullable', 'date', 'before_or_equal:today'],
        ];
    }

    public function messages(): array
    {
        return [
            'identificacion.regex' => 'La identificación debe tener 10 dígitos y no puede contener cuatro dígitos iguales consecutivos.',
            'identificacion.unique' => 'La identificación ya está registrada.',
        ];
    }
}
