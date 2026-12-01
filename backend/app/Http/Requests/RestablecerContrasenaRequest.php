<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class RestablecerContrasenaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'correo' => ['required', 'string', 'email', 'max:120'],
            'token' => ['required', 'string', 'size:64'],
            'contrasena' => [
                'required',
                'string',
                'min:8',
                'regex:/[A-Z]/',
                'regex:/[^A-Za-z0-9\s]/',
                'not_regex:/\s/',
                'confirmed',
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'contrasena.regex' => 'La contraseña debe incluir al menos una mayúscula y un signo, sin espacios.',
        ];
    }
}
