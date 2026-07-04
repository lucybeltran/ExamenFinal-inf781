<?php

namespace App\Policies;

use App\Models\Transfer;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

/**
 * TransferPolicy — Control de acceso a nivel de objeto para Transferencias.
 *
 * Asegura que únicamente el emisor original (dueño de la billetera origen)
 * pueda consultar, confirmar o cancelar una solicitud de transferencia.
 */
class TransferPolicy
{
    use HandlesAuthorization;

    /**
     * Determina si el usuario puede ver la transferencia.
     *
     * @param  User      $user
     * @param  Transfer  $transfer
     * @return bool
     */
    public function view(User $user, Transfer $transfer): bool
    {
        // Solo el emisor puede consultar la transferencia pendiente
        return $user->id === $transfer->senderWallet->user_id;
    }

    /**
     * Determina si el usuario puede confirmar la transferencia.
     *
     * @param  User      $user
     * @param  Transfer  $transfer
     * @return bool
     */
    public function confirm(User $user, Transfer $transfer): bool
    {
        return $user->id === $transfer->senderWallet->user_id;
    }

    /**
     * Determina si el usuario puede cancelar la transferencia.
     *
     * @param  User      $user
     * @param  Transfer  $transfer
     * @return bool
     */
    public function cancel(User $user, Transfer $transfer): bool
    {
        return $user->id === $transfer->senderWallet->user_id;
    }
}
