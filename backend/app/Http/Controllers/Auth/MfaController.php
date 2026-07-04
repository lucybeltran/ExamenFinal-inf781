<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\MfaConfirmRequest;
use App\Http\Requests\Auth\MfaVerifyRequest;
use App\Services\MfaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * MfaController — Gestiona la habilitación, confirmación y login del MFA/TOTP (RF-03).
 */
class MfaController extends Controller
{
    private const COOKIE_NAME = 'refresh_token';
    private const COOKIE_TTL_MINUTES = 10080;

    public function __construct(
        private readonly MfaService $mfaService
    ) {}

    /**
     * POST /api/v1/auth/mfa/enable
     *
     * Habilita el setup inicial de Google Authenticator.
     * Retorna el código QR en base64.
     */
    public function enable(Request $request): JsonResponse
    {
        $user = $request->user();
        $result = $this->mfaService->generateSetup($user, $request);

        return response()->json($result);
    }

    /**
     * POST /api/v1/auth/mfa/confirm
     *
     * Valida el primer código ingresado por el usuario para habilitar el TOTP definitivamente.
     */
    public function confirm(MfaConfirmRequest $request): JsonResponse
    {
        $user = $request->user();
        $this->mfaService->confirmActivation($user, $request->input('totp_code'), $request);

        return response()->json([
            'message' => 'Autenticación multifactor activada de forma segura en tu cuenta.'
        ]);
    }

    /**
     * POST /api/v1/auth/mfa/verify
     *
     * Paso 2 de Login: recibe el mfa_ticket y el código de 6 dígitos del Authenticator.
     * Retorna el Access Token y establece la cookie HttpOnly de Refresh Token (RS-07, RS-10).
     */
    public function verify(MfaVerifyRequest $request): JsonResponse
    {
        $result = $this->mfaService->verifyLoginTicket(
            $request->input('mfa_ticket'),
            $request->input('totp_code'),
            $request
        );

        return (new \App\Http\Resources\UserResource($result['user']))->additional([
            'access_token' => $result['access_token'],
            'expires_in'   => $result['expires_in'],
        ])->response()->withCookie($this->generateCookie($result['refresh_token']));
    }

    // =========================================================================
    // Helpers
    // =========================================================================

    private function generateCookie(string $token)
    {
        return cookie()->make(
            self::COOKIE_NAME,
            $token,
            self::COOKIE_TTL_MINUTES,
            '/',
            null,
            true, // Secure
            true, // HttpOnly
            false,
            'Strict' // SameSite=Strict
        );
    }
}
