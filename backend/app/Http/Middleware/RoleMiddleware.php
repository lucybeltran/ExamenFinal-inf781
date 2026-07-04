<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * RoleMiddleware — Control de Acceso Basado en Roles (RBAC).
 *
 * Exige que el usuario autenticado posea un rol específico para acceder
 * a determinados recursos en el servidor (RS-02).
 */
class RoleMiddleware
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     * @param  string  $role  El rol exigido (ej. 'ADMIN', 'USER')
     */
    public function handle(Request $request, Closure $next, string $role): Response
    {
        $user = $request->user();

        // Validar que el usuario esté autenticado y su rol coincida
        if (! $user || $user->role !== $role) {
            return response()->json([
                'error' => 'No tienes autorización para acceder a este recurso.'
            ], 403);
        }

        return $next($request);
    }
}
