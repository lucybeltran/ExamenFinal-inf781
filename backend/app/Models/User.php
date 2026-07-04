<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\HasMany;
use PHPOpenSourceSaver\JWTAuth\Contracts\JWTSubject;

class User extends Authenticatable implements JWTSubject
{
    use HasFactory, HasUuids;

    /**
     * Usando $guarded vacío para que HasUuids pueda
     * asignar uuid sin restricciones de mass-assignment.
     * La protección contra mass-assignment se hace en los Form Requests.
     */
    protected $guarded = [];

    /**
     * Campos NUNCA expuestos en respuestas JSON ni toArray().
     */
    protected $hidden = [
        'id',           // ID interno — solo UUID es público
        'password',
        'totp_secret',
    ];

    protected $casts = [
        'email_verified_at'      => 'datetime',
        'locked_until'           => 'datetime',
        'is_active'              => 'boolean',
        'totp_enabled'           => 'boolean',
        'failed_login_attempts'  => 'integer',
    ];

    /**
     * HasUuids: indica cuál columna es el UUID auto-generado.
     * Laravel la llenará automáticamente en cada INSERT.
     */
    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    // -------------------------------------------------------------------------
    // Relaciones Eloquent
    // -------------------------------------------------------------------------

    /** Un usuario tiene exactamente una billetera (creada al registrarse). */
    public function wallet(): HasOne
    {
        return $this->hasOne(Wallet::class);
    }

    /** Un usuario puede tener múltiples refresh tokens (sesiones activas). */
    public function refreshTokens(): HasMany
    {
        return $this->hasMany(RefreshToken::class);
    }

    /** Historial de auditoría del usuario. */
    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class);
    }

    // -------------------------------------------------------------------------
    // JWTSubject: requerido por jwt-auth
    // -------------------------------------------------------------------------

    /** Clave incluida en el claim "sub" del JWT. */
    public function getJWTIdentifier(): mixed
    {
        return $this->id;
    }

    /** Claims personalizados incluidos en el payload del JWT. */
    public function getJWTCustomClaims(): array
    {
        return [
            'role' => $this->role,
        ];
    }

    // -------------------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------------------

    public function isAdmin(): bool
    {
        return $this->role === 'ADMIN';
    }

    public function isLocked(): bool
    {
        return $this->locked_until !== null && $this->locked_until->isFuture();
    }
}
