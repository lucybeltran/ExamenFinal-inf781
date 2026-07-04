<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * AuditLogResource — Transformación segura de la bitácora de auditoría.
 */
class AuditLogResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'event'      => $this->event,
            'ip_address' => $this->ip_address,
            'user_agent' => $this->user_agent,
            'metadata'   => $this->metadata,
            'created_at' => $this->created_at?->toIso8601String(),
            'user'       => $this->user ? [
                'uuid'      => $this->user->uuid,
                'full_name' => $this->user->full_name,
                'email'     => $this->user->email,
            ] : null,
        ];
    }
}
