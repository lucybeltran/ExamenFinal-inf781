<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('refresh_tokens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')
                ->constrained('users')
                ->cascadeOnDelete();
            // SHA-256 del token opaco — NUNCA el token en texto plano
            $table->string('token_hash')->unique();
            // Todas las rotaciones de una sesión comparten el mismo family_id.
            // Si se detecta reúso → revocar toda la familia.
            $table->uuid('family_id');
            $table->boolean('is_revoked')->default(false);
            $table->timestamp('expires_at');
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'is_revoked']);
            $table->index('family_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('refresh_tokens');
    }
};
