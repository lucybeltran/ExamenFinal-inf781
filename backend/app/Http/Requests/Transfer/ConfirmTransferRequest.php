<?php

namespace App\Http\Requests\Transfer;

use Illuminate\Foundation\Http\FormRequest;

/**
 * ConfirmTransferRequest — Validación para la confirmación de una transferencia pendiente.
 */
class ConfirmTransferRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            // Código TOTP es opcional en la estructura, pero validado en la lógica si monto > 500 Bs
            'totp_code' => ['nullable', 'string', 'size:6', 'regex:/^[0-9]+$/'],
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
