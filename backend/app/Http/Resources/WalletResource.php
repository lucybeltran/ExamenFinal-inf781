<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * WalletResource — Transformación segura de la entidad Wallet.
 */
class WalletResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'uuid'       => $this->uuid,
            'balance'    => (float) $this->balance,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
