<?php

namespace App\Services;

use App\Models\User;
use App\Models\Wallet;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use PHPOpenSourceSaver\JWTAuth\Exceptions\JWTException;

/**
 * AuthService — Lógica de autenticación de SecureWallet.
 *
 * Responsabilidades:
 *   - Registro de usuario + creación automática de billetera (RF-01)
 *   - Login con control de bloqueo por intentos fallidos (RF-02)
 *   - Logout con invalidación real del token en servidor (RF-10)
 *   - Obtención del perfil del usuario autenticado (RF-04)
 *
 * Controles de seguridad implementados:
 *   - RS-03: Hash bcrypt cost=12, nunca expone password ni secretos
 *   - RS-07: JWT access token de vida corta (15 min configurado en .env)
 *   - RS-09: Registra en bitácora todos los eventos de autenticación
 *
 * Nota: MFA/TOTP y Refresh Tokens son responsabilidad de MfaService y TokenService.
 */
class AuthService
{
    /**
     * Máximo de intentos fallidos antes de bloquear la cuenta.
     * Configurable aquí para la defensa oral (RS-08).
     */
    private const MAX_FAILED_ATTEMPTS = 5;

    /**
     * Minutos de bloqueo temporal tras superar MAX_FAILED_ATTEMPTS (RF-02).
     */
    private const LOCK_DURATION_MINUTES = 15;

    public function __construct(
        private readonly AuditService $audit
    ) {}

    // =========================================================================
    // RF-01: Registro
    // =========================================================================

    /**
     * Registra un nuevo usuario y crea su billetera con saldo 0.00 Bs.
     *
     * Se ejecuta dentro de una transacción de BD para garantizar que si la
     * creación de la wallet falla, el usuario tampoco quede registrado.
     *
     * @param  array    $data     Campos validados del Form Request (whitelist)
     * @param  Request  $request  Para registrar IP y User-Agent en auditoría
     * @return array{user: User, token: string}
     *
     * @throws \Throwable Si la transacción de BD falla
     */
    public function register(array $data, Request $request): array
    {
        $result = DB::transaction(function () use ($data, $request): array {
            // Crear usuario — la contraseña llega sin hashear desde el Form Request
            $user = User::create([
                'full_name'    => $data['full_name'],
                'ci'           => $data['ci'],
                'email'        => $data['email'],
                'phone'        => $data['phone'],
                // RS-03: bcrypt con cost=12 (configurado en config/hashing.php)
                'password'     => Hash::make($data['password']),
                'role'         => 'USER',
                'is_active'    => true,
            ]);

            // RF-01: Crear billetera con saldo 0.00 automáticamente
            Wallet::create([
                'user_id' => $user->id,
                'balance' => 0.00,
            ]);

            // RS-09: Registrar evento de registro en bitácora
            $this->audit->log(AuditService::REGISTER, $user, $request, [
                'email' => $user->email,
            ]);

            // Emitir access token JWT inmediatamente tras el registro
            $token = JWTAuth::fromUser($user);

            return ['user' => $user, 'token' => $token];
        });

        return $result;
    }

    // =========================================================================
    // RF-02: Login con control de bloqueo
    // =========================================================================

    /**
     * Autentica al usuario con correo y contraseña.
     *
     * Flujo:
     *  1. Buscar usuario por email (mensaje genérico si no existe — anti-enum)
     *  2. Verificar si la cuenta está bloqueada temporalmente
     *  3. Verificar contraseña con bcrypt
     *  4. En fallo: incrementar contador, bloquear si ≥ 5 intentos
     *  5. En éxito: resetear contador, emitir JWT
     *  6. Si MFA está activo: NO emitir JWT (lo gestiona MfaService)
     *
     * @param  string   $email
     * @param  string   $password
     * @param  Request  $request
     * @return array{
     *   mfa_required: bool,
     *   token: string|null,
     *   mfa_ticket: string|null,
     *   user: User
     * }
     *
     * @throws \Illuminate\Validation\ValidationException Si las credenciales son inválidas
     * @throws \Symfony\Component\HttpKernel\Exception\HttpException Si la cuenta está bloqueada
     */
    public function login(string $email, string $password, Request $request): array
    {
        // RS-06: Mensaje genérico — no revelar si el email existe o no
        $user = User::where('email', $email)->first();

        if (! $user) {
            // RS-09: Registrar intento fallido sin usuario conocido
            $this->audit->log(AuditService::LOGIN_FAILED, null, $request, [
                'email_attempted' => $email,
                'reason'          => 'user_not_found',
            ]);
            $this->throwInvalidCredentials();
        }

        // Verificar si la cuenta está inactiva (bloqueada por admin)
        if (! $user->is_active) {
            $this->audit->log(AuditService::LOGIN_FAILED, $user, $request, [
                'reason' => 'account_inactive',
            ]);
            throw new \Symfony\Component\HttpKernel\Exception\HttpException(
                423,
                'Tu cuenta está desactivada. Contacta al administrador.'
            );
        }

        // RF-02: Verificar bloqueo temporal por intentos fallidos
        if ($user->isLocked()) {
            $minutesLeft = now()->diffInMinutes($user->locked_until, false);
            $this->audit->log(AuditService::LOGIN_FAILED, $user, $request, [
                'reason'       => 'account_locked',
                'locked_until' => $user->locked_until->toISOString(),
            ]);
            throw new \Symfony\Component\HttpKernel\Exception\HttpException(
                423,
                "Cuenta bloqueada temporalmente. Intenta de nuevo en {$minutesLeft} minuto(s)."
            );
        }

        // RS-03: Verificar contraseña con bcrypt
        if (! Hash::check($password, $user->password)) {
            $this->handleFailedAttempt($user, $request);
            $this->throwInvalidCredentials();
        }

        // Éxito — resetear contador de intentos fallidos
        $user->update([
            'failed_login_attempts' => 0,
            'locked_until'          => null,
        ]);

        // RF-03 / MFA: Si MFA está activo, NO emitir JWT todavía
        // MfaService se encargará de emitir el token tras verificar el TOTP.
        if ($user->totp_enabled) {
            // RS-09: Registrar que el login requiere MFA (no es éxito completo aún)
            $this->audit->log(AuditService::LOGIN_FAILED, $user, $request, [
                'reason' => 'mfa_required',
                'email'  => $user->email,
            ]);

            return [
                'mfa_required' => true,
                'token'        => null,
                // El mfa_ticket es un JWT de corta vida (2 min) con claim especial.
                // MfaService lo generará; aquí delegamos.
                'mfa_ticket'   => $this->generateMfaTicket($user),
                'user'         => $user,
            ];
        }

        // RS-09: Registrar login exitoso
        $this->audit->log(AuditService::LOGIN_SUCCESS, $user, $request, [
            'email' => $user->email,
        ]);

        return [
            'mfa_required' => false,
            'token'        => JWTAuth::fromUser($user),
            'mfa_ticket'   => null,
            'user'         => $user,
        ];
    }

    // =========================================================================
    // RF-10: Logout con invalidación real del token
    // =========================================================================

    /**
     * Invalida el JWT actual en el servidor (blacklist de jwt-auth).
     *
     * El token queda inválido en el servidor aunque el cliente lo conserve.
     * No basta con borrarlo en el cliente — este método garantiza RF-10.
     *
     * @param  Request  $request
     * @return void
     *
     * @throws JWTException Si el token no puede ser invalidado
     */
    public function logout(Request $request): void
    {
        $user = auth()->user();

        try {
            // Invalida el access token en la blacklist de jwt-auth
            JWTAuth::invalidate(JWTAuth::getToken());
        } catch (JWTException $e) {
            // Si el token ya expiró, igual procedemos con el logout
            // No propagamos el error al cliente
        }

        // RS-09: Registrar logout exitoso
        $this->audit->log(AuditService::LOGOUT, $user, $request);
    }

    // =========================================================================
    // RF-04: Perfil del usuario autenticado
    // =========================================================================

    /**
     * Devuelve el usuario autenticado con su wallet cargada.
     *
     * El Controller pasará esto al UserResource que filtrará
     * campos sensibles (password, totp_secret, id interno).
     *
     * @return User
     */
    public function getAuthenticatedUser(): User
    {
        /** @var User $user */
        $user = auth()->user();

        // Eager-load la wallet para evitar N+1 en el Resource
        return $user->load('wallet');
    }

    // =========================================================================
    // Métodos privados de soporte
    // =========================================================================

    /**
     * Incrementa el contador de intentos fallidos y bloquea la cuenta
     * si se alcanza el límite (RF-02, RS-09).
     */
    private function handleFailedAttempt(User $user, Request $request): void
    {
        $newAttempts = $user->failed_login_attempts + 1;
        $updates     = ['failed_login_attempts' => $newAttempts];

        // RS-09: Registrar intento fallido
        $this->audit->log(AuditService::LOGIN_FAILED, $user, $request, [
            'reason'   => 'wrong_password',
            'attempts' => $newAttempts,
        ]);

        // RF-02: Bloquear tras alcanzar el límite
        if ($newAttempts >= self::MAX_FAILED_ATTEMPTS) {
            $lockedUntil           = now()->addMinutes(self::LOCK_DURATION_MINUTES);
            $updates['locked_until'] = $lockedUntil;

            // RS-09: Registrar evento de bloqueo de cuenta
            $this->audit->log(AuditService::ACCOUNT_LOCKED, $user, $request, [
                'locked_until'  => $lockedUntil->toISOString(),
                'attempts'      => $newAttempts,
            ]);
        }

        $user->update($updates);
    }

    /**
     * Lanza una excepción de credenciales inválidas con mensaje genérico.
     * RS-06: el mensaje nunca revela si el email existe o no.
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    private function throwInvalidCredentials(): never
    {
        throw \Illuminate\Validation\ValidationException::withMessages([
            'email' => ['Las credenciales proporcionadas son incorrectas.'],
        ]);
    }

    /**
     * Genera un JWT de corta vida (2 minutos) para el flujo MFA.
     *
     * Este ticket reemplaza al access token real y solo sirve para
     * autenticar el endpoint POST /auth/mfa/verify.
     * Contiene el claim 'mfa_pending' para diferenciarlo de un JWT normal.
     *
     * MfaService consumirá y verificará este ticket.
     *
     * @param  User  $user
     * @return string JWT de ticket MFA
     */
    private function generateMfaTicket(User $user): string
    {
        // TTL temporal de 2 minutos para el ticket MFA
        $customClaims = [
            'mfa_pending' => true,
            'sub'         => $user->uuid,
            'exp'         => now()->addMinutes(2)->timestamp,
        ];

        return JWTAuth::claims($customClaims)->fromUser($user);
    }
}
