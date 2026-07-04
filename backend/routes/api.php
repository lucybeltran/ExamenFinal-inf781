<?php

use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\Auth\MfaController;
use App\Http\Controllers\Wallet\WalletController;
use App\Http\Controllers\Transfer\TransferController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes — SecureWallet (Prefijo base: /api/v1 registrado en bootstrap/app.php)
|--------------------------------------------------------------------------
*/

// =========================================================================
// RUTAS PÚBLICAS (Con Rate Limiting estricto para mitigar fuerza bruta)
// =========================================================================
Route::group(['middleware' => 'throttle:login'], function () {
    Route::post('/auth/register', [AuthController::class, 'register']);
    Route::post('/auth/login', [AuthController::class, 'login']);
    Route::post('/auth/mfa/verify', [MfaController::class, 'verify']);
});

Route::post('/auth/refresh', [AuthController::class, 'refresh'])
    ->middleware('throttle:refresh');


// =========================================================================
// RUTAS PROTEGIDAS (Exigen Access Token JWT válido)
// =========================================================================
Route::group(['middleware' => 'jwt.auth'], function () {

    // Autenticación & Cuenta
    Route::post('/auth/logout', [AuthController::class, 'logout']);
    Route::post('/auth/mfa/enable', [MfaController::class, 'enable']);
    Route::post('/auth/mfa/confirm', [MfaController::class, 'confirm']);
    Route::get('/me', [AuthController::class, 'me']);

    // Gestión de Billetera y Movimientos
    Route::get('/wallet', [WalletController::class, 'show']);
    Route::post('/wallet/topup', [WalletController::class, 'topup']);
    Route::get('/transactions', [WalletController::class, 'history']);

    // Transferencias Financieras
    // Crear transferencia exige Idempotency-Key y tiene rate limit de 10/min (RS-05, RS-08)
    Route::post('/transfers', [TransferController::class, 'create'])
        ->middleware(['idempotency', 'throttle:transfers']);

    Route::post('/transfers/{uuid}/confirm', [TransferController::class, 'confirm'])
        ->middleware('throttle:transfers');

    Route::post('/transfers/{uuid}/cancel', [TransferController::class, 'cancel']);

    // =========================================================================
    // RUTAS ADMINISTRATIVAS (Restringidas exclusivamente al rol ADMIN - RS-02)
    // =========================================================================
    Route::group(['prefix' => 'admin', 'middleware' => 'role:ADMIN'], function () {
        // Estas rutas se mapearán al AdminController en la siguiente fase
        Route::get('/users', [\App\Http\Controllers\Admin\AdminController::class, 'users']);
        Route::patch('/users/{uuid}/block', [\App\Http\Controllers\Admin\AdminController::class, 'block']);
        Route::get('/audit-logs', [\App\Http\Controllers\Admin\AdminController::class, 'auditLogs']);
    });
});
