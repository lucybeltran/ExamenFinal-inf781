<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * UserResource — Transformación segura de la entidad User.
 *
 * Remueve por completo IDs primarios internos, contraseñas y secretos TOTP.
 */
class UserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'uuid'         => $this->uuid,
            'full_name'    => $this->full_name,
            'email'        => $this->email,
            'phone'        => $this->phone,
            'ci'           => $this->ci,
            'role'         => $this->role,
            'totp_enabled' => (bool) $this->totp_enabled,
            'is_active'    => (bool) $this->is_active,
            // Cargar la billetera de manera segura si la relación fue pre-cargada
            'wallet'       => new WalletResource($this->whenLoaded('wallet')),
            'created_at'   => $this->created_at?->toIso8601String(),
        ];
    }
}
