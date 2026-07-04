<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Tabla INMUTABLE: solo se insertan registros, nunca se modifican ni eliminan.
 * No usa updated_at.
 */
class AuditLog extends Model
{
    // Deshabilitar updated_at — tabla append-only
    public const UPDATED_AT = null;

    protected $fillable = [
        'user_id',
        'event',
        'ip_address',
        'user_agent',
        'metadata',
    ];

    protected $casts = [
        'metadata'   => 'array',
        'created_at' => 'datetime',
    ];

    // -------------------------------------------------------------------------
    // Relaciones Eloquent
    // -------------------------------------------------------------------------

    /**
     * nullable: un log de LOGIN_FAILED puede no tener user_id
     * si el email no corresponde a ningún usuario.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
