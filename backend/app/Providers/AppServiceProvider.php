<?php

namespace App\Providers;

use App\Models\Transaction;
use App\Models\Transfer;
use App\Models\Wallet;
use App\Policies\TransactionPolicy;
use App\Policies\TransferPolicy;
use App\Policies\WalletPolicy;
use App\Services\AdminService;
use App\Services\AuditService;
use App\Services\AuthService;
use App\Services\MfaService;
use App\Services\TokenService;
use App\Services\TransferService;
use App\Services\WalletService;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use PragmaRX\Google2FA\Google2FA;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Google2FA como singleton — sin estado, reutilizable entre requests
        $this->app->singleton(Google2FA::class, fn () => new Google2FA());

        // Servicios de SecureWallet — singleton para reutilizar instancias
        $this->app->singleton(AuditService::class);
        $this->app->singleton(TokenService::class);
        $this->app->singleton(MfaService::class);
        $this->app->singleton(AuthService::class);
        $this->app->singleton(WalletService::class);
        $this->app->singleton(TransferService::class);
        $this->app->singleton(AdminService::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Registro explícito de políticas de autorización para cumplir RS-01 (BOLA / IDOR)
        Gate::policy(Wallet::class, WalletPolicy::class);
        Gate::policy(Transaction::class, TransactionPolicy::class);
        Gate::policy(Transfer::class, TransferPolicy::class);

        // RS-08: Rate Limiting
        // 1. Límite de login: máximo 5 intentos por minuto por dirección IP
        RateLimiter::for('login', function (Request $request) {
            return Limit::perMinute(5)->by($request->ip())->response(function (Request $request, array $headers) {
                return response()->json([
                    'error' => 'Demasiados intentos de acceso. Por favor, intenta de nuevo en un minuto.'
                ], 429, $headers);
            });
        });

        // 2. Límite de refresh tokens: máximo 5 solicitudes por minuto por dirección IP
        RateLimiter::for('refresh', function (Request $request) {
            return Limit::perMinute(5)->by($request->ip())->response(function (Request $request, array $headers) {
                return response()->json([
                    'error' => 'Demasiadas peticiones de renovación de sesión. Intenta en un minuto.'
                ], 429, $headers);
            });
        });

        // 3. Límite de transferencias: máximo 10 transacciones por minuto por usuario
        RateLimiter::for('transfers', function (Request $request) {
            return Limit::perMinute(10)->by($request->user()?->id ?: $request->ip())->response(function (Request $request, array $headers) {
                return response()->json([
                    'error' => 'Has excedido el límite de transferencias por minuto. Intenta en un minuto.'
                ], 429, $headers);
            });
        });
    }
}
