<?php

namespace App\Http\Requests\Wallet;

use Illuminate\Foundation\Http\FormRequest;

/**
 * TopupRequest — Validación para recarga de saldo simulada.
 */
class TopupRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            // El monto debe ser numérico y con un límite máximo por seguridad
            'amount' => ['required', 'numeric', 'min:0.01', 'max:10000.00'],
        ];
    }

    public function messages(): array
    {
        return [
            'amount.min' => 'El monto mínimo a recargar es 0.01 Bs.',
            'amount.max' => 'El monto máximo a recargar es 10,000.00 Bs.',
        ];
    }
}
