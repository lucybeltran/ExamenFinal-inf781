<?php

namespace Database\Seeders;

use App\Models\User;
use App\Models\Wallet;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use PragmaRX\Google2FA\Google2FA;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        $google2fa = new Google2FA();

        // -----------------------------------------------------------------------
        // ADMIN
        // -----------------------------------------------------------------------
        $admin = User::create([
            'full_name'            => 'Administrador Sistema',
            'ci'                   => '1000000',
            'email'                => 'admin@securewallet.com',
            'phone'                => '70000001',
            'password'             => Hash::make('Admin@2026Secure!'),
            'role'                 => 'ADMIN',
            'is_active'            => true,
            'totp_enabled'         => false,
        ]);

        Wallet::create([
            'user_id' => $admin->id,
            'balance' => 999999.00,
        ]);

        // -----------------------------------------------------------------------
        // USER 1 — con MFA habilitado
        // -----------------------------------------------------------------------
        $totpSecret1 = '3VZHU2MHDUOYL5NT';

        $user1 = User::create([
            'full_name'            => 'Maria Lopez Quispe',
            'ci'                   => '2000001',
            'email'                => 'maria@securewallet.com',
            'phone'                => '70000002',
            'password'             => Hash::make('User1@2026Secure!'),
            'role'                 => 'USER',
            'is_active'            => true,
            // El secreto se almacena encriptado con APP_KEY (AES-256-CBC)
            'totp_secret'          => \Illuminate\Support\Facades\Crypt::encryptString($totpSecret1),
            'totp_enabled'         => true,
        ]);

        Wallet::create([
            'user_id' => $user1->id,
            'balance' => 1500.00,
        ]);

        // -----------------------------------------------------------------------
        // USER 2 — con MFA habilitado
        // -----------------------------------------------------------------------
        $totpSecret2 = 'BZFMDNOCFYD52GFA';

        $user2 = User::create([
            'full_name'            => 'Carlos Mamani Flores',
            'ci'                   => '2000002',
            'email'                => 'carlos@securewallet.com',
            'phone'                => '70000003',
            'password'             => Hash::make('User2@2026Secure!'),
            'role'                 => 'USER',
            'is_active'            => true,
            'totp_secret'          => \Illuminate\Support\Facades\Crypt::encryptString($totpSecret2),
            'totp_enabled'         => true,
        ]);

        Wallet::create([
            'user_id' => $user2->id,
            'balance' => 850.50,
        ]);

        // Mostrar los secretos TOTP en consola (solo durante el seeder — para configurar Google Authenticator)
        $this->command->info('=== CREDENCIALES DE DEMO ===');
        $this->command->info('ADMIN   → admin@securewallet.com / Admin@2026Secure! (sin MFA)');
        $this->command->info('USER 1  → maria@securewallet.com / User1@2026Secure! (con MFA)');
        $this->command->info("  TOTP Secret (para Google Authenticator): {$totpSecret1}");
        $this->command->info('USER 2  → carlos@securewallet.com / User2@2026Secure! (con MFA)');
        $this->command->info("  TOTP Secret (para Google Authenticator): {$totpSecret2}");
    }
}
