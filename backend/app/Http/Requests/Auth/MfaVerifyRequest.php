<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;

/**
 * MfaVerifyRequest — Validación para el endpoint de login en dos pasos (/auth/mfa/verify).
 */
class MfaVerifyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'mfa_ticket' => ['required', 'string'],
            'totp_code'  => ['required', 'string', 'size:6', 'regex:/^[0-9]+$/'],
        ];
    }

    public function messages(): array
    {
        return [
            'totp_code.regex' => 'El código TOTP debe ser numérico.',
            'totp_code.size'  => 'El código TOTP debe tener exactamente 6 dígitos.',
        ];
    }
}
