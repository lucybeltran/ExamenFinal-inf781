<?php

namespace App\Http\Controllers\Transfer;

use App\Http\Resources\TransferResource;
use App\Http\Controllers\Controller;
use App\Http\Requests\Transfer\ConfirmTransferRequest;
use App\Http\Requests\Transfer\CreateTransferRequest;
use App\Services\TransferService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * TransferController — Controlador de transferencias de SecureWallet (RF-06, RF-07).
 *
 * Utiliza TransferService y aplica autorizaciones para evitar ataques BOLA/IDOR (RS-01).
 */
class TransferController extends Controller
{
    public function __construct(
        private readonly TransferService $transferService
    ) {}

    /**
     * POST /api/v1/transfers
     *
     * Inicia una transferencia (crea registro en estado PENDING_CONFIRMATION).
     */
    public function create(CreateTransferRequest $request): JsonResponse
    {
        $user = $request->user();
        $idempotencyKey = $request->header('Idempotency-Key');

        $transfer = $this->transferService->initiate(
            $user,
            $request->input('destinatario'),
            $request->input('monto'),
            $request->input('descripcion'),
            $idempotencyKey,
            $request
        );

        return (new TransferResource($transfer))
            ->response()
            ->setStatusCode(201);
    }

    /**
     * POST /api/v1/transfers/{uuid}/confirm
     *
     * Confirma una transferencia pendiente de validación (procesamiento final del saldo).
     */
    public function confirm(ConfirmTransferRequest $request, string $uuid): JsonResponse
    {
        $user = $request->user();

        // TransferService realiza internamente la verificación de pertenencia (BOLA) y delega a Policies
        $transfer = $this->transferService->confirm(
            $uuid,
            $request->input('totp_code'),
            $user,
            $request
        );

        return (new TransferResource($transfer))->additional([
            'message' => 'Transferencia confirmada y procesada con éxito.'
        ])->response();
    }

    /**
     * POST /api/v1/transfers/{uuid}/cancel
     *
     * Cancela una transferencia pendiente.
     */
    public function cancel(Request $request, string $uuid): JsonResponse
    {
        $user = $request->user();

        $transfer = $this->transferService->cancel(
            $uuid,
            $user,
            $request
        );

        return (new TransferResource($transfer))->additional([
            'message' => 'Transferencia cancelada con éxito.'
        ])->response();
    }
}
