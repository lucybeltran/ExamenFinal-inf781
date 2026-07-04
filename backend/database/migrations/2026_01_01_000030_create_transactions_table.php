<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('transactions', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('wallet_id')
                ->constrained('wallets')
                ->restrictOnDelete();
            // wallet contraparte: receptor en TRANSFER_SENT, emisor en TRANSFER_RECEIVED
            $table->foreignId('counterpart_wallet_id')
                ->nullable()
                ->constrained('wallets')
                ->restrictOnDelete();
            $table->foreignId('transfer_id')
                ->nullable()
                ->constrained('transfers')
                ->restrictOnDelete();
            $table->enum('type', ['TOPUP', 'TRANSFER_SENT', 'TRANSFER_RECEIVED']);
            $table->decimal('amount', 15, 2);
            // Saldo de la wallet DESPUÉS del movimiento — clave para auditoría histórica
            $table->decimal('balance_after', 15, 2);
            $table->string('description', 500)->nullable();
            $table->enum('status', ['COMPLETED', 'FAILED', 'CANCELLED'])->default('COMPLETED');
            $table->timestamps();

            $table->index(['wallet_id', 'created_at']);
            $table->index(['wallet_id', 'type']);
        });

        \DB::statement('ALTER TABLE transactions ADD CONSTRAINT transactions_amount_positive CHECK (amount > 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('transactions');
    }
};
