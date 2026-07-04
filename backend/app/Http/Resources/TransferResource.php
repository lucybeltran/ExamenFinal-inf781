<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * TransferResource — Representación de transferencias pendientes/confirmadas.
 */
class TransferResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $senderUser = $this->senderWallet?->user;
        $receiverUser = $this->receiverWallet?->user;

        return [
            'uuid'          => $this->uuid,
            'amount'        => (float) $this->amount,
            'description'   => $this->description,
            'status'        => $this->status,
            'requires_totp' => (bool) $this->requires_totp,
            'expires_in'    => $this->status === 'PENDING_CONFIRMATION' 
                ? (int) max(0, $this->expires_at->diffInSeconds(now(), false) * -1)
                : 0,
            'confirmed_at'  => $this->confirmed_at?->toIso8601String(),
            'created_at'    => $this->created_at?->toIso8601String(),
            // Traer información contextual y no IDs relacionales
            'sender' => $senderUser ? [
                'full_name' => $senderUser->full_name,
                'email'     => $senderUser->email,
            ] : null,
            'receiver' => $receiverUser ? [
                'full_name' => $receiverUser->full_name,
                'email'     => $receiverUser->email,
            ] : null,
        ];
    }
}
