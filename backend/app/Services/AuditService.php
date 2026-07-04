<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * AuditService — Bitácora de auditoría inmutable (RS-09).
 *
 * Responsabilidad única: insertar registros en audit_logs.
 * Esta tabla es append-only: nunca se hace UPDATE ni DELETE sobre ella.
 * Todos los Services llaman a este servicio para registrar eventos.
 */
class AuditService
{
    /**
     * Registra un evento en la bitácora de auditoría.
     *
     * @param  string       $event     Constante de evento (ej: 'LOGIN_SUCCESS')
     * @param  User|null    $user      Usuario que realizó la acción (null si no autenticado)
     * @param  Request      $request   Request HTTP para extraer IP y User-Agent
     * @param  array        $metadata  Datos adicionales del contexto del evento
     */
    public function log(
        string $event,
        ?User $user,
        Request $request,
        array $metadata = []
    ): void {
        AuditLog::create([
            'user_id'    => $user?->id,
            'event'      => $event,
            'ip_address' => $request->ip() ?? '0.0.0.0',
            'user_agent' => $request->userAgent() ?? 'unknown',
            'metadata'   => empty($metadata) ? null : $metadata,
        ]);
    }

    // -------------------------------------------------------------------------
    // Constantes de eventos — fuente de verdad para todos los Services
    // -------------------------------------------------------------------------

    public const LOGIN_SUCCESS        = 'LOGIN_SUCCESS';
    public const LOGIN_FAILED         = 'LOGIN_FAILED';
    public const ACCOUNT_LOCKED       = 'ACCOUNT_LOCKED';
    public const LOGOUT               = 'LOGOUT';
    public const MFA_ENABLED          = 'MFA_ENABLED';
    public const MFA_VERIFY_FAILED    = 'MFA_VERIFY_FAILED';
    public const MFA_VERIFIED         = 'MFA_VERIFIED';
    public const TOKEN_REUSE_DETECTED = 'TOKEN_REUSE_DETECTED';
    public const TOPUP                = 'TOPUP';
    public const TRANSFER_INITIATED   = 'TRANSFER_INITIATED';
    public const TRANSFER_CONFIRMED   = 'TRANSFER_CONFIRMED';
    public const TRANSFER_CANCELLED   = 'TRANSFER_CANCELLED';
    public const ADMIN_USER_BLOCKED   = 'ADMIN_USER_BLOCKED';
    public const ADMIN_USER_UNBLOCKED = 'ADMIN_USER_UNBLOCKED';
    public const REGISTER             = 'REGISTER';
}
