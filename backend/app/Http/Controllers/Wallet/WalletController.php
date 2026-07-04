<?php

namespace App\Http\Controllers\Wallet;

use App\Http\Resources\TransactionResource;
use App\Http\Resources\WalletResource;
use App\Http\Controllers\Controller;
use App\Http\Requests\Wallet\TopupRequest;
use App\Services\WalletService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * WalletController — Controlador de saldo, recargas e historial (RF-04, RF-05, RF-08).
 *
 * Utiliza WalletService para ejecutar la lógica de negocio y aplica las Policies (RS-01).
 */
class WalletController extends Controller
{
    public function __construct(
        private readonly WalletService $walletService
    ) {}

    /**
     * GET /api/v1/wallet
     *
     * Muestra la billetera del usuario autenticado.
     */
    public function show(Request $request): WalletResource
    {
        $user = $request->user();
        $wallet = $this->walletService->getWalletForUser($user);

        // Autorizar a través de WalletPolicy
        Gate::authorize('view', $wallet);

        return new WalletResource($wallet);
    }

    /**
     * POST /api/v1/wallet/topup
     *
     * Recarga simulada de saldo.
     */
    public function topup(TopupRequest $request): JsonResponse
    {
        $user = $request->user();
        $wallet = $this->walletService->getWalletForUser($user);

        // Autorizar a través de WalletPolicy
        Gate::authorize('topup', $wallet);

        $updatedWallet = $this->walletService->topup(
            $user,
            $request->input('amount'),
            $request
        );

        return (new WalletResource($updatedWallet))->additional([
            'message' => 'Recarga completada con éxito.'
        ])->response();
    }

    /**
     * GET /api/v1/transactions
     *
     * Historial de movimientos paginado.
     */
    public function history(Request $request)
    {
        $user = $request->user();
        $history = $this->walletService->getTransactionHistory(
            $user,
            $request->only('type'),
            (int) $request->input('per_page', 15)
        );

        return TransactionResource::collection($history);
    }
}
