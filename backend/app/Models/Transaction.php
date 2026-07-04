<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Transaction extends Model
{
    use HasUuids;

    protected $guarded = [];



    protected $hidden = [
        'id',
        'wallet_id',
        'counterpart_wallet_id',
        'transfer_id',
    ];

    protected $casts = [
        'amount'       => 'decimal:2',
        'balance_after'=> 'decimal:2',
    ];

    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    // -------------------------------------------------------------------------
    // Relaciones Eloquent
    // -------------------------------------------------------------------------

    /** Wallet protagonista de este movimiento. */
    public function wallet(): BelongsTo
    {
        return $this->belongsTo(Wallet::class);
    }

    /** Wallet contraparte (destino en TRANSFER_SENT, origen en TRANSFER_RECEIVED). */
    public function counterpartWallet(): BelongsTo
    {
        return $this->belongsTo(Wallet::class, 'counterpart_wallet_id');
    }

    /** Transfer que originó este registro (null para TOPUP). */
    public function transfer(): BelongsTo
    {
        return $this->belongsTo(Transfer::class);
    }
}
