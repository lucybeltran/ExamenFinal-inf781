<?php

namespace App\Policies;

use App\Models\User;
use App\Models\Wallet;
use Illuminate\Auth\Access\HandlesAuthorization;

/**
 * WalletPolicy — Control de acceso a nivel de objeto para Billeteras.
 *
 * Implementa la seguridad RS-01 (BOLA / IDOR) a nivel de la billetera.
 * Valida la propiedad mediante la relación directa 'user_id' en la base de datos.
 */
class WalletPolicy
{
    use HandlesAuthorization;

    /**
     * Determina si el usuario puede ver la información y saldo de la billetera.
     *
     * @param  User    $user
     * @param  Wallet  $wallet
     * @return bool
     */
    public function view(User $user, Wallet $wallet): bool
    {
        return $user->id === $wallet->user_id;
    }

    /**
     * Determina si el usuario puede realizar una recarga (topup) sobre esta billetera.
     *
     * @param  User    $user
     * @param  Wallet  $wallet
     * @return bool
     */
    public function topup(User $user, Wallet $wallet): bool
    {
        return $user->id === $wallet->user_id;
    }
}
