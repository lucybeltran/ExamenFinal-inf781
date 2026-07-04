<?php

namespace App\Http\Requests\Transfer;

use Illuminate\Foundation\Http\FormRequest;

/**
 * CreateTransferRequest — Validación para iniciar una transferencia.
 */
class CreateTransferRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            // Destinatario: Correo electrónico o Teléfono celular
            'destinatario' => ['required', 'string', 'max:255'],
            // RF-06: Monto entre 1.00 Bs y 5,000.00 Bs
            'monto'        => ['required', 'numeric', 'min:1.00', 'max:5000.00'],
            'descripcion'  => ['nullable', 'string', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return [
            'monto.min' => 'El monto mínimo por transferencia es 1.00 Bs.',
            'monto.max' => 'El monto máximo por transferencia es 5,000.00 Bs.',
        ];
    }
}
