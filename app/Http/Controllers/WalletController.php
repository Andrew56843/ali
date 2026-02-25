<?php

namespace App\Http\Controllers;

use App\Services\WalletService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class WalletController extends Controller
{
    public function __construct(
        private readonly WalletService $walletService
    ) {}

    /**
     * Создать pending-депозит (например, вызов из webhook/сканера блокчейна)
     */
    public function createPendingDeposit(Request $request): JsonResponse
    {
        $data = $request->validate([
            'user_id'        => ['required', 'integer', 'exists:users,id'],
            'asset'          => ['required', 'string', 'max:16'],
            'amount'         => ['required', 'string'], // decimal строкой
            'blockchain_txid'=> ['required', 'string', 'max:191'],
            'confirmations'  => ['nullable', 'integer', 'min:0'],
        ]);
        $tx = $this->walletService->createPendingDeposit(
            userId: (int) $data['user_id'],
            asset: $data['asset'],
            amount: $data['amount'],
            blockchainTxid: $data['blockchain_txid'],
            confirmations: (int) ($data['confirmations'] ?? 0),
        );
        return response()->json([
            'success' => true,
            'data' => [
                'transaction_id' => $tx->id,
                'type' => $tx->type,
                'status' => $tx->status,
                'confirmations' => $tx->confirmations,
            ],
        ]);
    }
    /**
     * Подтвердить депозит (баланс увеличится только здесь)
     */
    public function confirmDeposit(Request $request): JsonResponse
    {
        $data = $request->validate([
            'transaction_id'         => ['required', 'integer', 'exists:wallet_transactions,id'],
            'required_confirmations' => ['nullable', 'integer', 'min:1'],
        ]);
        $tx = $this->walletService->confirmDeposit(
            transactionId: (int) $data['transaction_id'],
            requiredConfirmations: (int) ($data['required_confirmations'] ?? 1),
        );
        return response()->json([
            'success' => true,
            'data' => [
                'transaction_id' => $tx->id,
                'status' => $tx->status,
            ],
        ]);
    }
    /**
     * Списание средств (withdraw / payment / fee) — минимально через withdraw
     */
    public function withdraw(Request $request): JsonResponse
    {
        $data = $request->validate([
            'user_id'          => ['required', 'integer', 'exists:users,id'],
            'asset'            => ['required', 'string', 'max:16'],
            'amount'           => ['required', 'string'], // decimal строкой
            'idempotency_key'  => ['required', 'string', 'max:100'],
            'note'             => ['nullable', 'string', 'max:255'],
        ]);
        $tx = $this->walletService->withdraw(
            userId: (int) $data['user_id'],
            asset: $data['asset'],
            amount: $data['amount'],
            idempotencyKey: $data['idempotency_key'],
            note: $data['note'] ?? null,
        );
        return response()->json([
            'success' => true,
            'data' => [
                'transaction_id' => $tx->id,
                'type' => $tx->type,
                'status' => $tx->status,
                'amount' => $tx->amount,
            ],
        ]);
    }
}
