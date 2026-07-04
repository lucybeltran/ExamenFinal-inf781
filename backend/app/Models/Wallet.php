<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Wallet extends Model
{
    use HasUuids;

    protected $guarded = [];

    protected $hidden = [
        'id',       // ID interno — solo UUID es público (RS-01)
        'user_id',
    ];

    protected $casts = [
        'balance' => 'decimal:2',
    ];

    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    // -------------------------------------------------------------------------
    // Relaciones Eloquent
    // -------------------------------------------------------------------------

    /** La billetera pertenece a un único usuario. */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Todos los movimientos (recargas + envíos + recepciones) de esta billetera. */
    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }

    /** Transferencias donde esta billetera es el emisor. */
    public function sentTransfers(): HasMany
    {
        return $this->hasMany(Transfer::class, 'sender_wallet_id');
    }

    /** Transferencias donde esta billetera es el receptor. */
    public function receivedTransfers(): HasMany
    {
        return $this->hasMany(Transfer::class, 'receiver_wallet_id');
    }
}
