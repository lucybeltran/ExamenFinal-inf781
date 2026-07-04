<?php

namespace App\Services;

use App\Models\User;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use PHPOpenSourceSaver\JWTAuth\Exceptions\JWTException;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use PragmaRX\Google2FA\Google2FA;

/**
 * MfaService — Autenticación Multifactor (TOTP / Google Authenticator).
 *
 * Responsabilidades:
 *   - Generar secreto TOTP y código QR para activación (RF-03)
 *   - Confirmar activación de MFA tras verificar el primer código
 *   - Verificar código TOTP en el flujo de login (RF-03)
 *   - Verificar código TOTP en el flujo de transferencias > 500 Bs (RF-07)
 *
 * Invariantes de seguridad:
 *   - totp_secret NUNCA se devuelve en respuestas JSON
 *   - totp_secret se almacena encriptado con AES-256-CBC (APP_KEY)
 *   - Se usa Crypt::encryptString() / Crypt::decryptString(), nunca Base64 crudo
 *   - El QR encapsula el secret en formato otpauth:// (necesario por diseño)
 *   - El mfa_ticket es un JWT de 2 min con claim 'mfa_pending = true'
 */
class MfaService
{
    /**
     * Nombre de la aplicación mostrado en Google Authenticator.
     * Configurable en .env (GOOGLE2FA_ISSUER).
     */
    private string $issuer;

    /**
     * Ventana de tolerancia para drift de reloj (en pasos de 30 segundos).
     * window=1 acepta el código actual ± 30 segundos.
     * Para la defensa se puede ajustar a 0 para mayor rigor.
     */
    private const TOTP_WINDOW = 3;

    public function __construct(
        private readonly Google2FA      $google2fa,
        private readonly AuditService   $audit,
        private readonly TokenService   $tokenService,
    ) {
        $this->issuer = config('google2fa.issuer', 'SecureWallet');
    }

    // =========================================================================
    // PASO 1: Generar configuración MFA (POST /auth/mfa/enable)
    // =========================================================================

    /**
     * Genera el secreto TOTP, lo encripta y devuelve el QR para el frontend.
     *
     * Flujo de activación:
     *   1. Generar secreto TOTP aleatorio (16 chars Base32)
     *   2. Encriptar con AES-256-CBC usando APP_KEY → guardar en BD
     *   3. Construir URL otpauth:// compatible con Google Authenticator
     *   4. Renderizar QR como SVG → enviar como data URI
     *   5. totp_enabled permanece false hasta confirmar con primer código
     *
     * ⚠️  El QR contiene el secreto en la URL otpauth://. Esto es intencional
     *     y necesario para que Google Authenticator lo configure. El secreto
     *     NO se devuelve como campo JSON independiente (solo dentro del QR).
     *
     * @param  User     $user
     * @param  Request  $request
     * @return array{qr_code: string, message: string}
     *
     * @throws \RuntimeException Si el usuario ya tiene MFA activo
     */
    public function generateSetup(User $user, Request $request): array
    {
        if ($user->totp_enabled) {
            throw new \RuntimeException('MFA ya está activo en esta cuenta.');
        }

        // 1. Generar secreto TOTP (16 chars Base32 = 80 bits de entropía)
        $rawSecret = $this->google2fa->generateSecretKey();

        // 2. RS-03: Encriptar con AES-256-CBC antes de persistir
        $user->update([
            'totp_secret'  => Crypt::encryptString($rawSecret),
            'totp_enabled' => false, // Solo se activa al confirmar con primer código
        ]);

        // 3. Construir URI otpauth:// para Google Authenticator
        $otpauthUrl = $this->google2fa->getQRCodeUrl(
            $this->issuer,   // company / issuer
            $user->email,    // account holder identifier
            $rawSecret       // secret (en claro — solo para el QR)
        );

        // 4. Renderizar QR como SVG (200×200 px)
        $qrSvg = $this->renderQrSvg($otpauthUrl);

        // RS-09: Registrar inicio de activación MFA
        $this->audit->log(AuditService::MFA_ENABLED, $user, $request, [
            'stage' => 'setup_initiated',
        ]);

        return [
            // Data URI — el frontend renderiza directamente con <img src="...">
            'qr_code' => 'data:image/svg+xml;base64,' . base64_encode($qrSvg),
            'message' => 'Escanea el código QR con Google Authenticator y confirma con el primer código.',
        ];
    }

    // =========================================================================
    // PASO 2: Confirmar activación (verificar primer código TOTP)
    // =========================================================================

    /**
     * Confirma la activación de MFA verificando el primer código del usuario.
     *
     * Solo establece totp_enabled = true si el código es correcto.
     * Esto garantiza que el usuario efectivamente configuró Google Authenticator
     * antes de que MFA entre en efecto.
     *
     * @param  User     $user
     * @param  string   $totpCode  Código de 6 dígitos ingresado por el usuario
     * @param  Request  $request
     * @return bool
     *
     * @throws \Symfony\Component\HttpKernel\Exception\HttpException Si el código es inválido
     */
    public function confirmActivation(User $user, string $totpCode, Request $request): bool
    {
        // No puede confirmar si no hay secreto pendiente
        if (! $user->totp_secret) {
            throw new \Symfony\Component\HttpKernel\Exception\HttpException(
                400,
                'Primero debes iniciar la configuración de MFA con /auth/mfa/enable.'
            );
        }

        if (! $this->verifyCode($user, $totpCode)) {
            // RS-09: Registrar verificación fallida
            $this->audit->log(AuditService::MFA_VERIFY_FAILED, $user, $request, [
                'stage' => 'activation',
            ]);
            throw new \Symfony\Component\HttpKernel\Exception\HttpException(
                422,
                'Código TOTP incorrecto. Verifica que el reloj de tu dispositivo esté sincronizado.'
            );
        }

        // Activar MFA definitivamente
        $user->update(['totp_enabled' => true]);

        // RS-09: Registrar activación completa
        $this->audit->log(AuditService::MFA_ENABLED, $user, $request, [
            'stage' => 'activated',
        ]);

        return true;
    }

    // =========================================================================
    // PASO 3: Login con MFA (POST /auth/mfa/verify)
    // =========================================================================

    /**
     * Completa el flujo de login con MFA verificando el mfa_ticket y el código TOTP.
     *
     * El mfa_ticket es un JWT de 2 minutos emitido por AuthService::login()
     * cuando el usuario tiene totp_enabled = true. Contiene el claim
     * 'mfa_pending = true' que lo distingue de un access token real.
     *
     * Flujo:
     *   1. Decodificar y validar mfa_ticket (firma + expiración + claim)
     *   2. Resolver al usuario mediante el claim 'sub' (UUID)
     *   3. Verificar código TOTP contra el secreto del usuario
     *   4. Emitir access token + refresh token reales
     *
     * @param  string   $mfaTicket  JWT de 2 min con claim mfa_pending = true
     * @param  string   $totpCode   Código de 6 dígitos del Google Authenticator
     * @param  Request  $request
     * @return array{
     *   access_token: string,
     *   refresh_token: string,
     *   expires_in: int,
     *   user: User
     * }
     *
     * @throws \Symfony\Component\HttpKernel\Exception\HttpException
     */
    public function verifyLoginTicket(
        string $mfaTicket,
        string $totpCode,
        Request $request
    ): array {
        // 1. Validar y decodificar el mfa_ticket
        $user = $this->resolveUserFromTicket($mfaTicket);

        // 2. Verificar código TOTP
        if (! $this->verifyCode($user, $totpCode)) {
            // RS-09: Registrar intento fallido de MFA en login
            $this->audit->log(AuditService::MFA_VERIFY_FAILED, $user, $request, [
                'stage' => 'login',
            ]);
            throw new \Symfony\Component\HttpKernel\Exception\HttpException(
                422,
                'Código TOTP incorrecto.'
            );
        }

        // 3. Emitir access token JWT real (15 min)
        $accessToken = JWTAuth::fromUser($user);

        // 4. Emitir refresh token y almacenar hash en BD
        $refreshToken = $this->tokenService->createToken($user, $request);

        // RS-09: Registrar login exitoso con MFA
        $this->audit->log(AuditService::MFA_VERIFIED, $user, $request, [
            'stage' => 'login_success',
        ]);

        return [
            'access_token'  => $accessToken,
            'refresh_token' => $refreshToken,
            'expires_in'    => config('jwt.ttl') * 60, // en segundos
            'user'          => $user,
        ];
    }

    // =========================================================================
    // Verificación TOTP para transferencias > 500 Bs (RF-07)
    // =========================================================================

    /**
     * Verifica el código TOTP antes de confirmar una transferencia.
     *
     * Llamado exclusivamente desde TransferService::confirm() cuando
     * Transfer::requires_totp = true (monto > 500.00 Bs).
     *
     * Es un método independiente y reutilizable: no emite tokens,
     * no modifica estado, solo valida y registra en auditoría.
     *
     * @param  User     $user       Usuario que confirma la transferencia
     * @param  string   $totpCode   Código de 6 dígitos
     * @param  Request  $request
     * @param  string   $transferUuid  UUID de la transfer (para la auditoría)
     * @return void
     *
     * @throws \Symfony\Component\HttpKernel\Exception\HttpException Si el código es inválido
     */
    public function verifyTransferCode(
        User $user,
        string $totpCode,
        Request $request,
        string $transferUuid
    ): void {
        if (! $this->verifyCode($user, $totpCode)) {
            $this->audit->log(AuditService::MFA_VERIFY_FAILED, $user, $request, [
                'stage'         => 'transfer_confirmation',
                'transfer_uuid' => $transferUuid,
            ]);
            throw new \Symfony\Component\HttpKernel\Exception\HttpException(
                422,
                'Código TOTP incorrecto. La transferencia no fue confirmada.'
            );
        }
        // Si es correcto, el flujo continúa en TransferService sin excepción.
        // No se registra aquí: TransferService registrará TRANSFER_CONFIRMED.
    }

    // =========================================================================
    // Método público genérico — usado por confirmActivation, verifyLoginTicket
    // y verifyTransferCode
    // =========================================================================

    /**
     * Verifica un código TOTP contra el secreto almacenado del usuario.
     *
     * Desencripta el totp_secret con Crypt::decryptString() (AES-256-CBC)
     * antes de pasarlo a Google2FA. El secreto crudo nunca abandona este método.
     *
     * @param  User    $user
     * @param  string  $totpCode  Código de 6 dígitos
     * @return bool
     */
    public function verifyCode(User $user, string $totpCode): bool
    {
        if (! $user->totp_secret) {
            return false;
        }

        // RS-03: Desencriptar con la clave de la aplicación (APP_KEY)
        $rawSecret = Crypt::decryptString($user->totp_secret);

        // Validar con Google2FA (window=1 → tolerancia de ±30 segundos)
        return (bool) $this->google2fa->verifyKey(
            $rawSecret,
            $totpCode,
            self::TOTP_WINDOW
        );
    }

    // =========================================================================
    // Métodos privados de soporte
    // =========================================================================

    /**
     * Resuelve y valida el mfa_ticket JWT emitido por AuthService.
     *
     * Verifica:
     *   - Firma del JWT (integridad)
     *   - Expiración (2 minutos desde emisión)
     *   - Claim 'mfa_pending = true' (distingue ticket de access token real)
     *
     * @param  string  $mfaTicket
     * @return User
     *
     * @throws \Symfony\Component\HttpKernel\Exception\HttpException
     */
    private function resolveUserFromTicket(string $mfaTicket): User
    {
        try {
            // Decodificar sin autenticar todavía — solo extraer payload
            $payload = JWTAuth::setToken($mfaTicket)->getPayload();

            // Verificar claim obligatorio — distingue ticket de access token real
            if (! $payload->get('mfa_pending')) {
                throw new \Symfony\Component\HttpKernel\Exception\HttpException(
                    401,
                    'Token de MFA inválido.'
                );
            }

            // Resolver usuario desde el claim 'sub' (UUID del usuario)
            $userUuid = $payload->get('sub');
            $user     = User::where('uuid', $userUuid)->first();

            if (! $user) {
                throw new \Symfony\Component\HttpKernel\Exception\HttpException(
                    401,
                    'Token de MFA inválido.'
                );
            }

            // Verificar que la cuenta sigue activa al momento de verificar
            if (! $user->is_active) {
                throw new \Symfony\Component\HttpKernel\Exception\HttpException(
                    423,
                    'Tu cuenta está desactivada.'
                );
            }

            return $user;

        } catch (JWTException $e) {
            // Token expirado, malformado o firma inválida
            throw new \Symfony\Component\HttpKernel\Exception\HttpException(
                401,
                'El ticket MFA ha expirado o es inválido. Inicia sesión nuevamente.'
            );
        }
    }

    /**
     * Renderiza un código QR como SVG usando BaconQrCode v3.
     *
     * El SVG se devuelve como string para que el llamador lo codifique
     * como data URI (base64) sin necesidad de sistema de archivos.
     *
     * @param  string  $content  URL otpauth:// a codificar en el QR
     * @return string  Contenido SVG como string
     */
    private function renderQrSvg(string $content): string
    {
        $renderer = new ImageRenderer(
            new RendererStyle(200),  // 200 × 200 px
            new SvgImageBackEnd()
        );

        $writer = new Writer($renderer);

        return $writer->writeString($content);
    }
}
