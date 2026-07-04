<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\AuditLogResource;
use App\Http\Resources\UserResource;
use App\Services\AdminService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * AdminController — Controlador para el panel de administración (RF-09, RS-02).
 *
 * Expone endpoints protegidos por el middleware de rol ADMIN.
 */
class AdminController extends Controller
{
    public function __construct(
        private readonly AdminService $adminService
    ) {}

    /**
     * GET /api/v1/admin/users
     *
     * Listado paginado de usuarios del sistema.
     */
    public function users(Request $request): AnonymousResourceCollection
    {
        $users = $this->adminService->getUsersList(
            (int) $request->input('per_page', 15)
        );

        return UserResource::collection($users);
    }

    /**
     * PATCH /api/v1/admin/users/{uuid}/block
     *
     * Activa o desactiva (bloquea) una cuenta de usuario.
     */
    public function block(Request $request, string $uuid): JsonResponse
    {
        $admin = $request->user();
        $updatedUser = $this->adminService->toggleUserStatus($uuid, $admin, $request);

        return (new UserResource($updatedUser))->additional([
            'message' => $updatedUser->is_active 
                ? 'Cuenta de usuario activada con éxito.' 
                : 'Cuenta de usuario bloqueada con éxito.'
        ])->response();
    }

    /**
     * GET /api/v1/admin/audit-logs
     *
     * Bitácora de auditoría del sistema de manera paginada.
     */
    public function auditLogs(Request $request): AnonymousResourceCollection
    {
        $logs = $this->adminService->getSystemAuditLogs(
            (int) $request->input('per_page', 25)
        );

        return AuditLogResource::collection($logs);
    }
}
