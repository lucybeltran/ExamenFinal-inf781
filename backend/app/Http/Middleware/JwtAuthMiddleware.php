<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use PHPOpenSourceSaver\JWTAuth\Exceptions\JWTException;
use PHPOpenSourceSaver\JWTAuth\Exceptions\TokenExpiredException;
use PHPOpenSourceSaver\JWTAuth\Exceptions\TokenInvalidException;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Symfony\Component\HttpFoundation\Response;

/**
 * JwtAuthMiddleware — Valida y autentica peticiones usando JSON Web Tokens.
 *
 * Captura e intercepta excepciones de JWT, devolviendo respuestas JSON estructuradas
 * en lugar de stack traces HTML (cumpliendo RS-06 y RS-07).
 */
class JwtAuthMiddleware
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        try {
            // Intenta autenticar al usuario a través del token en la cabecera Authorization
            if (! $user = JWTAuth::parseToken()->authenticate()) {
                return response()->json([
                    'error' => 'Usuario no encontrado.'
                ], 401);
            }
        } catch (TokenExpiredException $e) {
            return response()->json([
                'error' => 'El token ha expirado. Por favor, renuévalo.'
            ], 401);
        } catch (TokenInvalidException $e) {
            return response()->json([
                'error' => 'Token de autenticación inválido.'
            ], 401);
        } catch (JWTException $e) {
            return response()->json([
                'error' => 'Token de autenticación ausente o malformado.'
            ], 401);
        }

        // Comprobación adicional de seguridad: Cuenta bloqueada o inactiva
        if (! $user->is_active) {
            return response()->json([
                'error' => 'Tu cuenta ha sido desactivada por un administrador.'
            ], 423);
        }

        return $next($request);
    }
}
