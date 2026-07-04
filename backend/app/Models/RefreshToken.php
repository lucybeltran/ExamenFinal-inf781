<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RefreshToken extends Model
{
    protected $fillable = [
        'user_id',
        'token_hash',   // SHA-256 del token opaco — nunca el token crudo
        'family_id',    // UUID de familia para detección de reúso
        'is_revoked',
        'expires_at',
        'ip_address',
        'user_agent',
    ];

    /**
     * El token_hash NUNCA se expone. Este modelo no se serializa a JSON directamente.
     */
    protected $hidden = [
        'token_hash',
    ];

    protected $casts = [
        'is_revoked' => 'boolean',
        'expires_at' => 'datetime',
    ];

    // -------------------------------------------------------------------------
    // Relaciones Eloquent
    // -------------------------------------------------------------------------

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    // -------------------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------------------

    public function isValid(): bool
    {
        return ! $this->is_revoked && $this->expires_at->isFuture();
    }
}
