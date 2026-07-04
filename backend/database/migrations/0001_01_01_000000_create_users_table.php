<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();                                            // BIGINT interno (nunca expuesto)
            $table->uuid('uuid')->unique();                          // UUID público para URLs y JWT
            $table->string('full_name');
            $table->string('ci', 20)->unique();                      // Cédula de Identidad
            $table->string('email')->unique();
            $table->string('phone', 20)->unique();
            $table->string('password');                              // bcrypt cost=12, nunca en JSON
            $table->enum('role', ['USER', 'ADMIN'])->default('USER');
            $table->boolean('is_active')->default(true);
            $table->timestamp('email_verified_at')->nullable();
            $table->unsignedTinyInteger('failed_login_attempts')->default(0);
            $table->timestamp('locked_until')->nullable();           // Bloqueo temporal 15 min
            $table->text('totp_secret')->nullable();                 // AES-256 encriptado
            $table->boolean('totp_enabled')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('users');
    }
};
