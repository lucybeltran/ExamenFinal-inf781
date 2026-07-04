<?php

namespace App\Services;

use App\Models\Transaction;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * WalletService — Lógica de gestión de la billetera y transacciones.
 *
 * Responsabilidades:
 *   - Obtener información segura de la billetera propia (RF-04).
 *   - Realizar recargas de saldo (simuladas) (RF-05).
 *   - Consultar el historial paginado de movimientos (RF-08).
 *
 * Controles de seguridad:
 *   - RS-01 (BOLA/IDOR): No se exponen IDs numéricos internos. Las consultas
 *     se restringen al usuario autenticado.
 *   - RS-05 (Diseño Seguro): Uso de transacciones de base de datos con bloqueo
 *     pesimista (lockForUpdate) para evitar condiciones de carrera en recargas.
 *   - RS-09 (Bitácora): Registro detallado de recargas en auditoría.
 */
class WalletService
{
    public function __construct(
        private readonly AuditService $audit
    ) {}

    // =========================================================================
    // RF-04: Consultar saldo y datos de la billetera
    // =========================================================================

    /**
     * Obtiene la billetera asociada al usuario autenticado.
     *
     * Al usar Eloquent, se retorna la instancia del modelo. El Resource
     * se encargará de remover los campos internos sensibles (id, user_id)
     * exponiendo únicamente el UUID, balance y fechas.
     *
     * @param  User  $user  Usuario para el cual consultar
     * @return Wallet
     */
    public function getWalletForUser(User $user): Wallet
    {
        // Retorna la billetera directamente desde la relación (sin exponer id de BD)
        return $user->wallet ?? throw new HttpException(404, 'Billetera no encontrada.');
    }

    // =========================================================================
    // RF-05: Recarga de saldo (Simulada)
    // =========================================================================

    /**
     * Incrementa el saldo de la billetera del usuario y registra la recarga.
     *
     * Todo el proceso se encapsula en una transacción de base de datos para
     * mantener la consistencia transaccional (RS-05). Además, se realiza un
     * bloqueo pesimista (lockForUpdate) sobre el registro de la billetera.
     *
     * @param  User     $user
     * @param  float    $amount   Monto a recargar (debe ser mayor a 0)
     * @param  Request  $request  Contexto HTTP para logs de auditoría
     * @return Wallet   Billetera actualizada
     *
     * @throws HttpException
     */
    public function topup(User $user, float $amount, Request $request): Wallet
    {
        // Validación de monto mínimo a nivel de lógica de negocio
        if ($amount <= 0) {
            throw new HttpException(422, 'El monto de la recarga debe ser mayor a 0.');
        }

        // Limitar la recarga máxima simulada por seguridad (ej. 10,000 Bs)
        if ($amount > 10000.00) {
            throw new HttpException(422, 'El monto máximo permitido por recarga simulada es de 10,000.00 Bs.');
        }

        return DB::transaction(function () use ($user, $amount, $request) {
            // RS-05: SELECT FOR UPDATE para bloquear la fila de la billetera y evitar condiciones de carrera.
            /** @var Wallet $wallet */
            $wallet = Wallet::where('user_id', $user->id)
                ->lockForUpdate()
                ->first();

            if (!$wallet) {
                throw new HttpException(404, 'Billetera no encontrada.');
            }

            // Incrementar saldo
            $oldBalance = (float) $wallet->balance;
            $newBalance = $oldBalance + $amount;
            $wallet->update(['balance' => $newBalance]);

            // Registrar movimiento de transacción de tipo TOPUP
            Transaction::create([
                'wallet_id'             => $wallet->id,
                'counterpart_wallet_id' => null, // No hay contraparte en recargas
                'transfer_id'           => null, // No viene de una transferencia
                'type'                  => 'TOPUP',
                'amount'                => $amount,
                'balance_after'         => $newBalance,
                'description'           => 'Recarga simulada de saldo',
                'status'                => 'COMPLETED',
            ]);

            // RS-09: Auditoría inmutable de la recarga
            $this->audit->log(AuditService::TOPUP, $user, $request, [
                'wallet_uuid' => $wallet->uuid,
                'amount'      => $amount,
                'old_balance' => $oldBalance,
                'new_balance' => $newBalance,
            ]);

            return $wallet;
        });
    }

    // =========================================================================
    // RF-08: Historial de movimientos paginado
    // =========================================================================

    /**
     * Obtiene el historial de transacciones (TOPUP, TRANSFER_SENT, TRANSFER_RECEIVED)
     * del usuario autenticado de manera paginada.
     *
     * @param  User   $user
     * @param  array  $filters  Filtros opcionales (ej. 'type')
     * @param  int    $perPage  Paginación (por defecto 15 items)
     * @return LengthAwarePaginator
     */
    public function getTransactionHistory(User $user, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        $wallet = $this->getWalletForUser($user);

        $query = Transaction::where('wallet_id', $wallet->id)
            ->with(['counterpartWallet.user', 'transfer']) // Eager-load contrapartes
            ->orderBy('created_at', 'desc');

        // Filtrado opcional por tipo (TOPUP, TRANSFER_SENT, TRANSFER_RECEIVED)
        if (!empty($filters['type'])) {
            $query->where('type', $filters['type']);
        }

        return $query->paginate($perPage);
    }
}
