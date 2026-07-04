<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * TransactionResource — Representación de movimientos financieros para el historial (RF-08).
 */
class TransactionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        // Obtener datos del usuario contraparte si la billetera está cargada
        $counterpartUser = $this->counterpartWallet?->user;

        return [
            'uuid'          => $this->uuid,
            'type'          => $this->type,
            'amount'        => (float) $this->amount,
            'balance_after' => (float) $this->balance_after,
            'description'   => $this->description,
            'status'        => $this->status,
            'created_at'    => $this->created_at?->toIso8601String(),
            // Estructura simplificada para no exponer llaves foráneas
            'counterpart'   => $counterpartUser ? [
                'full_name' => $counterpartUser->full_name,
                'email'     => $counterpartUser->email,
            ] : null,
        ];
    }
}
