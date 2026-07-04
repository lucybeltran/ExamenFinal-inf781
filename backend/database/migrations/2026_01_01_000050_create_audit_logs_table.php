<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Tabla INMUTABLE: solo INSERT, nunca UPDATE ni DELETE.
        // Garantiza trazabilidad completa (RS-09).
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            // nullable: registrar intentos de login con email inválido (user_id desconocido)
            $table->foreignId('user_id')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->string('event', 100);        // LOGIN_SUCCESS, LOGIN_FAILED, etc.
            $table->string('ip_address', 45);
            $table->text('user_agent');
            // Datos contextuales del evento (monto, destinatario, etc.)
            $table->json('metadata')->nullable();
            // Sin updated_at — tabla append-only
            $table->timestamp('created_at');

            $table->index(['user_id', 'event']);
            $table->index('created_at');
            $table->index('event');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
    }
};
