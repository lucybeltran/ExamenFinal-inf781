<?php

namespace App\Services;

use App\Models\Transaction;
use App\Models\Transfer;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * TransferService — Lógica transaccional de transferencias entre billeteras.
 *
 * Responsabilidades:
 *   - Crear transferencia pendiente (doble paso de confirmación) (RF-06, RF-07).
 *   - Confirmar transferencia con verificación TOTP (>500 Bs), bloqueo pesimista y claves de idempotencia (RF-07, RS-05).
 *   - Cancelar y expirar transferencias pendientes.
 *
 * Controles de seguridad:
 *   - RS-01 (BOLA/IDOR): Búsqueda por UUID, validación de pertenencia.
 *   - RS-05 (Integridad/Concurrencia): lockForUpdate ordenado para evitar deadlocks, claves de idempotencia.
 *   - RS-09 (Bitácora): Logs de iniciación, confirmación, cancelación y expiración.
 */
class TransferService
{
    private const TRANSFER_TTL_SECONDS = 120; // 2 minutos para confirmar (RF-07)
    private const MIN_AMOUNT = 1.00;
    private const MAX_AMOUNT = 5000.00;

    public function __construct(
        private readonly AuditService $audit,
        private readonly MfaService   $mfaService
    ) {}

    // =========================================================================
    // 1. CREAR TRANSFERENCIA (Paso 1 del flujo)
    // =========================================================================

    /**
     * Inicia una transferencia entre dos billeteras creando el registro en PENDING_CONFIRMATION.
     *
     * @param  User     $sender         Usuario emisor (autenticado)
     * @param  string   $destination    Correo o Teléfono del destinatario
     * @param  float    $amount         Monto a transferir
     * @param  string|null $description Comentario de la transferencia
     * @param  string   $idempotencyKey Hash o valor de la cabecera Idempotency-Key
     * @param  Request  $request
     * @return Transfer
     *
     * @throws HttpException
     */
    public function initiate(
        User $sender,
        string $destination,
        float $amount,
        ?string $description,
        string $idempotencyKey,
        Request $request
    ): Transfer {
        // RS-05: Control de Idempotencia. Si la clave ya existe, retornamos el registro existente.
        $existingTransfer = Transfer::where('idempotency_key', $idempotencyKey)->first();
        if ($existingTransfer) {
            return $existingTransfer;
        }

        // Validaciones de montos mínimos y máximos (RF-06)
        if ($amount < self::MIN_AMOUNT || $amount > self::MAX_AMOUNT) {
            throw new HttpException(422, sprintf('El monto debe estar entre %s Bs y %s Bs.', self::MIN_AMOUNT, self::MAX_AMOUNT));
        }

        // Buscar al destinatario (por correo o teléfono) (RF-06)
        $receiver = User::where('email', $destination)
            ->orWhere('phone', $destination)
            ->first();

        if (!$receiver) {
            throw new HttpException(422, 'El destinatario no existe en la plataforma.');
        }

        // El usuario no puede transferirse a sí mismo
        if ($sender->id === $receiver->id) {
            throw new HttpException(422, 'No puedes transferir saldo a tu propia billetera.');
        }

        return DB::transaction(function () use ($sender, $receiver, $amount, $description, $idempotencyKey, $request) {
            // Verificar billetera del emisor
            $senderWallet = $sender->wallet;
            if (!$senderWallet) {
                throw new HttpException(404, 'Billetera del emisor no encontrada.');
            }

            // Verificar billetera del receptor
            $receiverWallet = $receiver->wallet;
            if (!$receiverWallet) {
                throw new HttpException(404, 'Billetera del destinatario no encontrada.');
            }

            // Comprobación inicial de saldo (sin bloqueo pesimista todavía, solo informativo)
            if ($senderWallet->balance < $amount) {
                throw new HttpException(422, 'Saldo insuficiente para iniciar la transferencia.');
            }

            // Determinar si requiere TOTP para confirmación (Monto > 500.00 Bs) (RF-07)
            $requiresTotp = $amount > 500.00;

            $transfer = Transfer::create([
                'sender_wallet_id'   => $senderWallet->id,
                'receiver_wallet_id' => $receiverWallet->id,
                'amount'             => $amount,
                'description'        => $description,
                'status'             => 'PENDING_CONFIRMATION',
                'requires_totp'      => $requiresTotp,
                'idempotency_key'    => $idempotencyKey,
                'expires_at'         => now()->addSeconds(self::TRANSFER_TTL_SECONDS),
            ]);

            // RS-09: Log de auditoría
            $this->audit->log(AuditService::TRANSFER_INITIATED, $sender, $request, [
                'transfer_uuid' => $transfer->uuid,
                'receiver_email'=> $receiver->email,
                'amount'        => $amount,
                'requires_totp' => $requiresTotp,
            ]);

            return $transfer;
        });
    }

    // =========================================================================
    // 2. CONFIRMAR TRANSFERENCIA (Paso 2 del flujo)
    // =========================================================================

    /**
     * Confirma y ejecuta una transferencia pendiente, actualizando balances y registrando transacciones.
     *
     * @param  string      $uuid
     * @param  string|null $totpCode Required if requires_totp = true
     * @param  User        $user     Usuario autenticado (debe ser el emisor)
     * @param  Request     $request
     * @return Transfer
     *
     * @throws HttpException
     */
    public function confirm(string $uuid, ?string $totpCode, User $user, Request $request): Transfer
    {
        // Buscar transferencia por UUID
        $transfer = Transfer::where('uuid', $uuid)->first();
        if (!$transfer) {
            throw new HttpException(404, 'Transferencia no encontrada.');
        }

        // RS-01: BOLA Protection. Solo el emisor original puede confirmar esta transferencia.
        $senderWallet = $user->wallet;
        if (!$senderWallet || $transfer->sender_wallet_id !== $senderWallet->id) {
            throw new HttpException(403, 'No tienes autorización para confirmar esta transferencia.');
        }

        // Validar que esté pendiente
        if ($transfer->status !== 'PENDING_CONFIRMATION') {
            throw new HttpException(422, 'La transferencia no está pendiente de confirmación.');
        }

        // Verificar expiración (TTL 120s)
        if ($this->checkAndHandleExpiration($transfer, $request)) {
            throw new HttpException(422, 'La transferencia ha expirado. Por favor, crea una nueva.');
        }

        // RF-07: Si supera los 500 Bs, exigir y verificar TOTP
        if ($transfer->requires_totp) {
            if (empty($totpCode)) {
                throw new HttpException(422, 'Código de verificación TOTP requerido.');
            }
            $this->mfaService->verifyTransferCode($user, $totpCode, $request, $transfer->uuid);
        }

        return DB::transaction(function () use ($transfer, $request) {
            // RS-05: Prevención de Deadlocks mediante bloqueo ordenado
            // Siempre bloqueamos la billetera con el ID numérico más pequeño primero.
            $firstId  = min($transfer->sender_wallet_id, $transfer->receiver_wallet_id);
            $secondId = max($transfer->sender_wallet_id, $transfer->receiver_wallet_id);

            $lockedWallets = Wallet::whereIn('id', [$firstId, $secondId])
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            /** @var Wallet $senderWallet */
            $senderWallet = $lockedWallets->get($transfer->sender_wallet_id);
            /** @var Wallet $receiverWallet */
            $receiverWallet = $lockedWallets->get($transfer->receiver_wallet_id);

            // Verificar saldo nuevamente tras adquirir el lock pesimista
            if ($senderWallet->balance < $transfer->amount) {
                throw new HttpException(422, 'Saldo insuficiente para completar la transferencia.');
            }

            // Realizar débitos y créditos
            $newSenderBalance   = $senderWallet->balance - $transfer->amount;
            $newReceiverBalance = $receiverWallet->balance + $transfer->amount;

            $senderWallet->update(['balance' => $newSenderBalance]);
            $receiverWallet->update(['balance' => $newReceiverBalance]);

            // Registrar movimientos en la tabla transactions
            // 1. Salida para el emisor
            Transaction::create([
                'wallet_id'             => $senderWallet->id,
                'counterpart_wallet_id' => $receiverWallet->id,
                'transfer_id'           => $transfer->id,
                'type'                  => 'TRANSFER_SENT',
                'amount'                => $transfer->amount,
                'balance_after'         => $newSenderBalance,
                'description'           => $transfer->description,
                'status'                => 'COMPLETED',
            ]);

            // 2. Entrada para el receptor
            Transaction::create([
                'wallet_id'             => $receiverWallet->id,
                'counterpart_wallet_id' => $senderWallet->id,
                'transfer_id'           => $transfer->id,
                'type'                  => 'TRANSFER_RECEIVED',
                'amount'                => $transfer->amount,
                'balance_after'         => $newReceiverBalance,
                'description'           => $transfer->description,
                'status'                => 'COMPLETED',
            ]);

            // Actualizar estado de la transferencia
            $transfer->update([
                'status'       => 'CONFIRMED',
                'confirmed_at' => now(),
            ]);

            // RS-09: Log de auditoría
            $senderUser = $senderWallet->user;
            $this->audit->log(AuditService::TRANSFER_CONFIRMED, $senderUser, $request, [
                'transfer_uuid' => $transfer->uuid,
                'amount'        => $transfer->amount,
            ]);

            return $transfer;
        });
    }

    // =========================================================================
    // 3. CANCELAR TRANSFERENCIA
    // =========================================================================

    /**
     * Cancela una transferencia pendiente.
     *
     * @param  string  $uuid
     * @param  User    $user     Usuario autenticado
     * @param  Request $request
     * @return Transfer
     *
     * @throws HttpException
     */
    public function cancel(string $uuid, User $user, Request $request): Transfer
    {
        $transfer = Transfer::where('uuid', $uuid)->first();
        if (!$transfer) {
            throw new HttpException(404, 'Transferencia no encontrada.');
        }

        // RS-01: BOLA Protection. Solo el emisor original puede cancelar.
        $senderWallet = $user->wallet;
        if (!$senderWallet || $transfer->sender_wallet_id !== $senderWallet->id) {
            throw new HttpException(403, 'No tienes autorización para cancelar esta transferencia.');
        }

        if ($transfer->status !== 'PENDING_CONFIRMATION') {
            throw new HttpException(422, 'Solo se pueden cancelar transferencias pendientes.');
        }

        $transfer->update(['status' => 'CANCELLED']);

        // RS-09: Log de auditoría
        $this->audit->log(AuditService::TRANSFER_CANCELLED, $user, $request, [
            'transfer_uuid' => $transfer->uuid,
        ]);

        return $transfer;
    }

    // =========================================================================
    // 4. MÉTODOS DE CONTROL DE EXPIRACIÓN
    // =========================================================================

    /**
     * Verifica si una transferencia ha expirado y actualiza su estado si es necesario.
     *
     * @param  Transfer $transfer
     * @param  Request  $request
     * @return bool     True si expiró, False de lo contrario.
     */
    public function checkAndHandleExpiration(Transfer $transfer, Request $request): bool
    {
        if ($transfer->status !== 'PENDING_CONFIRMATION') {
            return false;
        }

        if ($transfer->expires_at->isPast()) {
            $transfer->update(['status' => 'EXPIRED']);

            // RS-09: Auditoría
            $senderUser = $transfer->senderWallet->user ?? null;
            $this->audit->log(AuditService::TRANSFER_CANCELLED, $senderUser, $request, [
                'transfer_uuid' => $transfer->uuid,
                'reason'        => 'expired',
            ]);

            return true;
        }

        return false;
    }
}
