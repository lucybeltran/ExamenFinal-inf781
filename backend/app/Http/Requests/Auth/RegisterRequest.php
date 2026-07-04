<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

/**
 * RegisterRequest — Validación estricta para registro de usuarios.
 *
 * Aplica políticas estrictas de contraseñas (RS-07) y simulación de CAPTCHA (RS-08).
 */
class RegisterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'full_name' => ['required', 'string', 'max:255', 'regex:/^[a-zA-Z\sñÑáéíóúÁÉÍÓÚ]+$/'],
            'ci'        => ['required', 'string', 'max:20', 'unique:users,ci', 'alpha_num'],
            'email'     => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'phone'     => ['required', 'string', 'max:20', 'unique:users,phone', 'regex:/^[0-9]+$/'],
            // RS-07: Mínimo 10 caracteres, letras mixtas (mayús/minús), números y caracteres especiales
            'password'  => [
                'required',
                'string',
                Password::min(10)
                    ->letters()
                    ->mixedCase()
                    ->numbers()
                    ->symbols()
            ],
            // RS-08: Captcha obligatorio
            'captcha_answer' => ['required', 'string', 'in:4'], // Simulación: Pregunta "2 + 2 = ?" -> respuesta "4"
        ];
    }

    public function messages(): array
    {
        return [
            'full_name.regex' => 'El nombre completo solo debe contener letras.',
            'phone.regex'     => 'El teléfono solo debe contener números.',
            'captcha_answer.in' => 'Respuesta de CAPTCHA incorrecta.',
        ];
    }
}
