<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * AdminService — Lógica de administración (Panel de control, bloqueos y auditoría).
 *
 * Responsabilidades:
 *   - Obtener el listado de usuarios (RF-09).
 *   - Bloquear/Desbloquear cuentas de usuario (RF-09).
 *   - Consultar la bitácora inmutable de auditoría (RF-09, RS-09).
 */
class AdminService
{
    public function __construct(
        private readonly AuditService $audit
    ) {}

    /**
     * Obtiene todos los usuarios de la plataforma con sus respectivas billeteras.
     *
     * @param  int  $perPage
     * @return LengthAwarePaginator
     */
    public function getUsersList(int $perPage = 15): LengthAwarePaginator
    {
        return User::with('wallet')
            ->orderBy('created_at', 'desc')
            ->paginate($perPage);
    }

    /**
     * Bloquea o desbloquea una cuenta de usuario.
     *
     * @param  string   $uuid     UUID del usuario objetivo
     * @param  User     $admin    Administrador que ejecuta la acción
     * @param  Request  $request
     * @return User
     *
     * @throws HttpException
     */
    public function toggleUserStatus(string $uuid, User $admin, Request $request): User
    {
        $user = User::where('uuid', $uuid)->first();

        if (!$user) {
            throw new HttpException(404, 'Usuario no encontrado.');
        }

        // Impedir que un administrador se bloquee a sí mismo
        if ($user->id === $admin->id) {
            throw new HttpException(422, 'No puedes bloquear tu propia cuenta de administrador.');
        }

        // Invertir estado
        $newStatus = !$user->is_active;
        $user->update(['is_active' => $newStatus]);

        // Registrar evento en auditoría (RS-09)
        $event = $newStatus ? AuditService::ADMIN_USER_UNBLOCKED : AuditService::ADMIN_USER_BLOCKED;
        $this->audit->log($event, $admin, $request, [
            'target_user_uuid'  => $user->uuid,
            'target_user_email' => $user->email,
        ]);

        return $user;
    }

    /**
     * Obtiene la bitácora inmutable de auditoría de todo el sistema (RS-09).
     *
     * @param  int  $perPage
     * @return LengthAwarePaginator
     */
    public function getSystemAuditLogs(int $perPage = 25): LengthAwarePaginator
    {
        return AuditLog::with('user')
            ->orderBy('created_at', 'desc')
            ->paginate($perPage);
    }
}
