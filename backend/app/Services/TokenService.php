<?php

namespace App\Services;

use App\Models\RefreshToken;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;

/**
 * TokenService — Gestión completa del ciclo de vida de Refresh Tokens.
 *
 * Implementa el patrón "Refresh Token Rotation" con detección de reúso
 * mediante "Token Family" (RS-07 del examen INF781).
 *
 * ┌─────────────────────────────────────────────────────────────────────┐
 * │                    FLUJO DE SEGURIDAD                               │
 * │                                                                     │
 * │  Login ──► createToken() ──► raw token al cliente                  │
 * │                 │                                                    │
 * │                 └── BD: hash(sha256, raw) + family_id               │
 * │                                                                     │
 * │  Refresh ──► rotateToken()                                         │
 * │               ├── Busca por hash(sha256, raw)                      │
 * │               ├── Si is_revoked = true → ATAQUE → revocar familia  │
 * │               ├── Si expirado → rechazar                           │
 * │               ├── Revocar token actual                             │
 * │               └── Crear nuevo token (misma familia)                │
 * │                                                                     │
 * │  Logout ──► revokeAllUserTokens() → revocar todas las familias    │
 * └─────────────────────────────────────────────────────────────────────┘
 *
 * Invariantes de seguridad:
 *   - El token crudo (raw) NUNCA se persiste en la BD.
 *   - Solo se almacena hash('sha256', $rawToken).
 *   - Cada token tiene exactamente un sucesor en su familia.
 *   - Un token revocado que llega al servidor indica sesión comprometida.
 */
class TokenService
{
    /**
     * Duración del Refresh Token en días.
     * Sincronizado con JWT_REFRESH_TTL del .env (10080 min = 7 días).
     */
    private const REFRESH_TOKEN_DAYS = 7;

    public function __construct(
        private readonly AuditService $audit
    ) {}

    // =========================================================================
    // CREAR — Emitir un nuevo Refresh Token al hacer login
    // =========================================================================

    /**
     * Crea un nuevo Refresh Token para el usuario autenticado.
     *
     * Genera una nueva familia (family_id = UUID v4) para esta sesión.
     * Cada sesión de login inicia una familia independiente. Esto permite
     * al usuario tener múltiples sesiones activas simultáneamente
     * (diferentes dispositivos) sin que interfieran entre sí.
     *
     * @param  User     $user
     * @param  Request  $request  Para capturar IP y User-Agent (auditoría)
     * @return string   Token crudo opaco — solo se envía esta vez al cliente
     */
    public function createToken(User $user, Request $request): string
    {
        // Generar token opaco criptográficamente seguro (256 bits)
        $rawToken = $this->generateRawToken();

        RefreshToken::create([
            'user_id'    => $user->id,
            'token_hash' => $this->hash($rawToken),
            // Nueva familia: todas las rotaciones de esta sesión la compartirán
            'family_id'  => (string) Str::uuid(),
            'is_revoked' => false,
            'expires_at' => now()->addDays(self::REFRESH_TOKEN_DAYS),
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        // El token crudo sale solo aquí — después solo existirá su hash en BD
        return $rawToken;
    }

    // =========================================================================
    // ROTAR — Intercambiar un Refresh Token válido por uno nuevo
    // =========================================================================

    /**
     * Rota el Refresh Token: verifica el actual, lo revoca y emite uno nuevo.
     *
     * Este es el corazón del sistema de seguridad de sesiones (RS-07).
     * Se ejecuta dentro de una transacción de BD para garantizar atomicidad:
     * nunca puede ocurrir que el token viejo sea revocado sin que el nuevo
     * sea creado, ni que ambos sean válidos simultáneamente.
     *
     * ┌── Rotación exitosa ───────────────────────────────────────────┐
     * │  Token A (válido) ──► revocado ──► Token B emitido           │
     * │  family_id se mantiene: A y B pertenecen a la misma sesión   │
     * └───────────────────────────────────────────────────────────────┘
     *
     * ┌── Reutilización detectada ────────────────────────────────────┐
     * │  Token A (ya revocado) llega al servidor                     │
     * │  ► Toda la familia es revocada                               │
     * │  ► Usuario forzado a re-autenticarse desde cero              │
     * └───────────────────────────────────────────────────────────────┘
     *
     * @param  string   $rawToken  Token crudo recibido del cliente
     * @param  Request  $request
     * @return array{
     *   access_token: string,
     *   refresh_token: string,
     *   expires_in: int
     * }
     *
     * @throws \Symfony\Component\HttpKernel\Exception\HttpException
     */
    public function rotateToken(string $rawToken, Request $request): array
    {
        $tokenHash = $this->hash($rawToken);

        return DB::transaction(function () use ($tokenHash, $request): array {

            // Buscar el token por su hash — nunca por el valor crudo
            $storedToken = RefreshToken::where('token_hash', $tokenHash)
                ->with('user')
                ->lockForUpdate()   // Bloqueo pesimista: evita condición de carrera
                ->first();

            // Token no encontrado en la BD — inválido
            if (! $storedToken) {
                throw new \Symfony\Component\HttpKernel\Exception\HttpException(
                    401,
                    'Refresh token inválido.'
                );
            }

            // ──────────────────────────────────────────────────────────────
            // DETECCIÓN DE REUTILIZACIÓN (RS-07)
            // Si el token ya fue revocado y alguien lo vuelve a presentar,
            // significa que:
            //   (a) el cliente está mal programado, o
            //   (b) un atacante robó el token anterior y está intentando usarlo.
            // En ambos casos: revocar toda la familia → sesión comprometida.
            // ──────────────────────────────────────────────────────────────
            if ($storedToken->is_revoked) {
                $this->revokeFamilyTokens($storedToken->family_id, $request, $storedToken->user);
                throw new \Symfony\Component\HttpKernel\Exception\HttpException(
                    401,
                    'Sesión comprometida. Por seguridad, debes iniciar sesión nuevamente.'
                );
            }

            // Verificar expiración
            if ($storedToken->expires_at->isPast()) {
                $storedToken->update(['is_revoked' => true]);
                throw new \Symfony\Component\HttpKernel\Exception\HttpException(
                    401,
                    'Tu sesión ha expirado. Inicia sesión nuevamente.'
                );
            }

            $user = $storedToken->user;

            // Verificar que el usuario sigue activo en BD (puede haber sido bloqueado por admin)
            if (! $user->is_active) {
                $this->revokeFamilyTokens($storedToken->family_id, $request, $user);
                throw new \Symfony\Component\HttpKernel\Exception\HttpException(
                    423,
                    'Tu cuenta está desactivada.'
                );
            }

            // ──────────────────────────────────────────────────────────────
            // ROTACIÓN: revocar token actual + emitir nuevo en la misma familia
            // ──────────────────────────────────────────────────────────────
            $storedToken->update(['is_revoked' => true]);

            $newRawToken  = $this->generateRawToken();
            $newExpiresAt = now()->addDays(self::REFRESH_TOKEN_DAYS);

            RefreshToken::create([
                'user_id'    => $user->id,
                'token_hash' => $this->hash($newRawToken),
                'family_id'  => $storedToken->family_id, // Misma familia — continuidad de sesión
                'is_revoked' => false,
                'expires_at' => $newExpiresAt,
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ]);

            // Emitir nuevo Access Token JWT (vida corta: 15 min)
            $newAccessToken = JWTAuth::fromUser($user);

            return [
                'access_token'  => $newAccessToken,
                'refresh_token' => $newRawToken,
                'expires_in'    => config('jwt.ttl') * 60, // segundos
            ];
        });
    }

    // =========================================================================
    // REVOCAR — Invalidar tokens al cerrar sesión
    // =========================================================================

    /**
     * Revoca todos los Refresh Tokens del usuario (todas las familias/sesiones).
     *
     * Se llama desde AuthService::logout(). Esto garantiza que, aunque el
     * cliente conserve un refresh token, no podrá obtener nuevos access tokens.
     *
     * Permite elegir entre:
     *   - Revocar solo la sesión actual (por family_id)
     *   - Revocar todas las sesiones del usuario (por user_id) — opción por defecto
     *
     * @param  User     $user
     * @param  Request  $request
     * @param  string|null  $familyId  Si null, revoca TODAS las sesiones del usuario
     */
    public function revokeAllUserTokens(User $user, Request $request, ?string $familyId = null): void
    {
        $query = RefreshToken::where('user_id', $user->id)
            ->where('is_revoked', false);

        if ($familyId !== null) {
            $query->where('family_id', $familyId);
        }

        $query->update(['is_revoked' => true]);
    }

    // =========================================================================
    // VERIFICAR — Validar un token para operaciones que lo requieran
    // =========================================================================

    /**
     * Verifica que un Refresh Token sea válido sin rotarlo.
     *
     * Útil para endpoints que necesitan verificar la sesión sin consumir el token.
     *
     * @param  string  $rawToken
     * @return RefreshToken|null  null si el token no es válido
     */
    public function findValidToken(string $rawToken): ?RefreshToken
    {
        return RefreshToken::where('token_hash', $this->hash($rawToken))
            ->where('is_revoked', false)
            ->where('expires_at', '>', now())
            ->with('user')
            ->first();
    }

    // =========================================================================
    // Métodos privados de soporte
    // =========================================================================

    /**
     * Revoca todos los tokens de una familia completa.
     *
     * Se invoca cuando se detecta reutilización de un token ya revocado.
     * Esto invalida todas las sesiones derivadas de esa familia,
     * protegiendo contra ataques de replay aunque el atacante tenga
     * tokens intermedios válidos.
     *
     * @param  string      $familyId
     * @param  Request     $request
     * @param  User|null   $user
     */
    private function revokeFamilyTokens(
        string $familyId,
        Request $request,
        ?User $user
    ): void {
        RefreshToken::where('family_id', $familyId)
            ->update(['is_revoked' => true]);

        // RS-09: Registrar el evento de detección de reutilización en auditoría
        $this->audit->log(
            AuditService::TOKEN_REUSE_DETECTED,
            $user,
            $request,
            ['family_id' => $familyId]
        );
    }

    /**
     * Genera un token opaco criptográficamente seguro.
     *
     * Usa 64 bytes de entropía (512 bits) → representado como 128 hex chars.
     * Este valor NUNCA se persiste — solo se almacena su hash SHA-256.
     *
     * @return string  Token crudo de 128 caracteres hexadecimales
     */
    private function generateRawToken(): string
    {
        return bin2hex(random_bytes(64));
    }

    /**
     * Calcula el hash SHA-256 del token para almacenamiento en BD.
     *
     * hash() de PHP es determinístico: el mismo input produce el mismo output,
     * lo que permite buscar en BD sin almacenar el valor original.
     *
     * @param  string  $rawToken
     * @return string  Hash hexadecimal de 64 caracteres
     */
    private function hash(string $rawToken): string
    {
        return hash('sha256', $rawToken);
    }
}
