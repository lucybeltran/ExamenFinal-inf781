<?php

namespace App\Policies;

use App\Models\Transaction;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

/**
 * TransactionPolicy — Control de acceso a nivel de objeto para Transacciones.
 *
 * Previene ataques BOLA / IDOR sobre el historial y detalle de transacciones.
 * Valida la propiedad mediante la relación de la billetera con el usuario.
 */
class TransactionPolicy
{
    use HandlesAuthorization;

    /**
     * Determina si el usuario puede consultar el detalle de una transacción.
     *
     * @param  User         $user
     * @param  Transaction  $transaction
     * @return bool
     */
    public function view(User $user, Transaction $transaction): bool
    {
        // Verifica si la billetera dueña de la transacción pertenece al usuario autenticado
        return $user->id === $transaction->wallet->user_id;
    }
}
