<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('transfers', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();                           // Expuesto en URL /transfers/{uuid}/confirm
            $table->foreignId('sender_wallet_id')
                ->constrained('wallets')
                ->restrictOnDelete();
            $table->foreignId('receiver_wallet_id')
                ->constrained('wallets')
                ->restrictOnDelete();
            $table->decimal('amount', 15, 2);                        // CHECK: 1.00 <= amount <= 5000.00
            $table->string('description', 500)->nullable();
            $table->enum('status', [
                'PENDING_CONFIRMATION',
                'CONFIRMED',
                'CANCELLED',
                'EXPIRED',
            ])->default('PENDING_CONFIRMATION');
            $table->boolean('requires_totp')->default(false);        // true si monto > 500 Bs
            $table->string('idempotency_key')->unique();             // Hash de Idempotency-Key header
            $table->timestamp('expires_at');                         // TTL 120 segundos desde creación
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamps();

            $table->index(['sender_wallet_id', 'status']);
            $table->index('idempotency_key');
        });

        \DB::statement('ALTER TABLE transfers ADD CONSTRAINT transfers_amount_range CHECK (amount >= 1.00 AND amount <= 5000.00)');
    }

    public function down(): void
    {
        Schema::dropIfExists('transfers');
    }
};
