<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wallets', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('user_id')
                ->unique()                        // 1 wallet por usuario
                ->constrained('users')
                ->cascadeOnDelete();
            $table->decimal('balance', 15, 2)->default(0.00);
            $table->timestamps();
        });

        // Constraint a nivel de BD: saldo nunca puede ser negativo
        \DB::statement('ALTER TABLE wallets ADD CONSTRAINT wallets_balance_non_negative CHECK (balance >= 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('wallets');
    }
};
