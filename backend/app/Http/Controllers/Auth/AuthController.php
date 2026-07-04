<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\RegisterRequest;
use App\Http\Resources\UserResource;
use App\Services\AuthService;
use App\Services\TokenService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * AuthController — Controlador de autenticación principal (Registro, Login, Logout, Refresh).
 *
 * Administra el ciclo de vida de la sesión. Emite Access Tokens por el canal JSON
 * y persiste Refresh Tokens en cookies HttpOnly, Secure y SameSite=Strict (RS-10).
 */
class AuthController extends Controller
{
    private const COOKIE_NAME = 'refresh_token';
    private const COOKIE_TTL_MINUTES = 10080; // 7 días

    public function __construct(
        private readonly AuthService $authService,
        private readonly TokenService $tokenService
    ) {}

    /**
     * POST /api/v1/auth/register
     */
    public function register(RegisterRequest $request): JsonResponse
    {
        $result = $this->authService->register($request->validated(), $request);

        // Crear Refresh Token inicial para la sesión
        $rawRefreshToken = $this->tokenService->createToken($result['user'], $request);

        return (new UserResource($result['user']))->additional([
            'access_token' => $result['token'],
            'expires_in'   => config('jwt.ttl') * 60,
        ])->response()->setStatusCode(201)->withCookie($this->generateCookie($rawRefreshToken));
    }

    /**
     * POST /api/v1/auth/login
     */
    public function login(LoginRequest $request): JsonResponse
    {
        $result = $this->authService->login($request->input('email'), $request->input('password'), $request);

        // Si requiere MFA, retornar ticket de corta vida para el paso 2
        if ($result['mfa_required']) {
            return response()->json([
                'mfa_required' => true,
                'mfa_ticket'   => $result['mfa_ticket'],
                'message'      => 'Verificación en dos pasos requerida.'
            ], 200);
        }

        // Si no tiene MFA, emitir refresh token y cookies
        $rawRefreshToken = $this->tokenService->createToken($result['user'], $request);

        return (new UserResource($result['user']))->additional([
            'mfa_required' => false,
            'access_token' => $result['token'],
            'expires_in'   => config('jwt.ttl') * 60,
        ])->response()->withCookie($this->generateCookie($rawRefreshToken));
    }

    /**
     * POST /api/v1/auth/refresh
     *
     * Lee el refresh token de la cookie HttpOnly y devuelve un nuevo set de tokens.
     */
    public function refresh(Request $request): JsonResponse
    {
        $refreshToken = $request->cookie(self::COOKIE_NAME);

        if (!$refreshToken) {
            throw new HttpException(401, 'Sesión no encontrada o expirada.');
        }

        $result = $this->tokenService->rotateToken($refreshToken, $request);

        return response()->json([
            'access_token' => $result['access_token'],
            'expires_in'   => $result['expires_in'],
        ])->withCookie($this->generateCookie($result['refresh_token']));
    }

    /**
     * POST /api/v1/auth/logout
     */
    public function logout(Request $request): JsonResponse
    {
        $user = $request->user();

        // 1. Invalidar token JWT actual
        $this->authService->logout($request);

        // 2. Revocar todos los refresh tokens de este usuario en base de datos (RF-10)
        if ($user) {
            $this->tokenService->revokeAllUserTokens($user, $request);
        }

        // 3. Eliminar la cookie limpiándola en el navegador
        return response()->json([
            'message' => 'Sesión cerrada exitosamente.'
        ])->withoutCookie(self::COOKIE_NAME);
    }

    /**
     * GET /api/v1/me
     */
    public function me(Request $request): UserResource
    {
        $user = $this->authService->getAuthenticatedUser();

        return new UserResource($user);
    }

    // =========================================================================
    // Helpers
    // =========================================================================

    /**
     * Genera una cookie segura de Refresh Token siguiendo las directivas RS-10.
     */
    private function generateCookie(string $token)
    {
        return cookie()->make(
            self::COOKIE_NAME,
            $token,
            self::COOKIE_TTL_MINUTES,
            '/',
            null,
            true, // Secure (Solo HTTPS)
            true, // HttpOnly (Inaccesible desde scripts frontend)
            false,
            'Strict' // SameSite=Strict (Previene ataques CSRF)
        );
    }
}
