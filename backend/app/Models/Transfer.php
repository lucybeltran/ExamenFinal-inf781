<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Transfer extends Model
{
    use HasUuids;

    protected $guarded = [];

    protected $hidden = [
        'id',
        'sender_wallet_id',
        'receiver_wallet_id',
        'idempotency_key',   // La key es del cliente, no se re-expone
    ];

    protected $casts = [
        'amount'        => 'decimal:2',
        'requires_totp' => 'boolean',
        'expires_at'    => 'datetime',
        'confirmed_at'  => 'datetime',
    ];

    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    // -------------------------------------------------------------------------
    // Relaciones Eloquent
    // -------------------------------------------------------------------------

    public function senderWallet(): BelongsTo
    {
        return $this->belongsTo(Wallet::class, 'sender_wallet_id');
    }

    public function receiverWallet(): BelongsTo
    {
        return $this->belongsTo(Wallet::class, 'receiver_wallet_id');
    }

    /**
     * Al confirmarse, genera dos filas en transactions
     * (TRANSFER_SENT para sender + TRANSFER_RECEIVED para receiver).
     */
    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }

    // -------------------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------------------

    public function isPendingConfirmation(): bool
    {
        return $this->status === 'PENDING_CONFIRMATION';
    }

    public function isExpired(): bool
    {
        return $this->expires_at->isPast();
    }
}
