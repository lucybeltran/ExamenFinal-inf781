<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;

/**
 * MfaConfirmRequest — Validación de código TOTP para confirmación de activación.
 */
class MfaConfirmRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'totp_code' => ['required', 'string', 'size:6', 'regex:/^[0-9]+$/'],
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
