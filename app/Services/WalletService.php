<?php

namespace App\Services;

use App\Models\Wallet;
use App\Models\WalletTransaction;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class WalletService
{
    /**
     * Создать (или получить) кошелек пользователя по активу
     */
    public function getOrCreateWallet(int $userId, string $asset): Wallet
    {
        return Wallet::query()->firstOrCreate(
            [
                'user_id' => $userId,
                'asset' => strtoupper($asset),
            ],
            [
                'balance' => '0',
            ]
        );
    }

    /**
     * Регистрируем входящий депозит как pending.
     * Баланс тут НЕ меняем (асинхронность блокчейна).
     *
     * Если webhook пришёл повторно с тем же txid — просто обновим confirmations.
     */
    public function createPendingDeposit(
        int $userId,
        string $asset,
        string $amount,
        string $blockchainTxid,
        int $confirmations = 0
    ): WalletTransaction {
        $this->assertPositiveAmount($amount);

        return DB::transaction(function () use ($userId, $asset, $amount, $blockchainTxid, $confirmations) {
            $wallet = $this->getOrCreateWallet($userId, $asset);
            $existing = WalletTransaction::query()
                ->where('wallet_id', $wallet->id)
                ->where('type', 'deposit')
                ->where('blockchain_txid', $blockchainTxid)
                ->lockForUpdate()
                ->first();
            if ($existing) {
                $existing->confirmations = max((int)$existing->confirmations, $confirmations);
                $existing->save();
                return $existing;
            }
            return WalletTransaction::query()->create([
                'wallet_id'       => $wallet->id,
                'type'            => 'deposit',
                'status'          => 'pending',
                'amount'          => $amount,
                'blockchain_txid' => $blockchainTxid,
                'confirmations'   => $confirmations,
                'note'            => 'Incoming blockchain deposit',
            ]);
        });
    }

    public function confirmDeposit(int $transactionId, int $requiredConfirmations = 1): WalletTransaction
    {
        return DB::transaction(function () use ($transactionId, $requiredConfirmations) {
            $tx = WalletTransaction::query()
                ->whereKey($transactionId)
                ->lockForUpdate()
                ->firstOrFail();
            if ($tx->type !== 'deposit') {
                throw ValidationException::withMessages([
                    'transaction' => 'Transaction is not a deposit',
                ]);
            }
            if ($tx->status === 'confirmed') {
                return $tx;
            }
            if ((int)$tx->confirmations < $requiredConfirmations) {
                throw ValidationException::withMessages([
                    'confirmations' => "Not enough confirmations. Required: {$requiredConfirmations}",
                ]);
            }
            $wallet = Wallet::query()
                ->whereKey($tx->wallet_id)
                ->lockForUpdate()
                ->firstOrFail();
            $wallet->balance = $this->add((string)$wallet->balance, (string)$tx->amount);
            $wallet->save();
            $tx->status = 'confirmed';
            $tx->save();
            return $tx;
        });
    }

    /**
     * Универсальное списание: withdraw / payment / fee
     * Риски:
     * - idempotency_key защищает от повторного списания
     * - lockForUpdate защищает от параллельного запроса
     */
    public function debit(
        int $userId,
        string $asset,
        string $amount,
        string $type, // withdraw | payment | fee
        string $idempotencyKey,
        ?string $note = null
    ): WalletTransaction {
        $this->assertPositiveAmount($amount);

        if (!in_array($type, ['withdraw', 'payment', 'fee'], true)) {
            throw ValidationException::withMessages([
                'type' => 'Allowed types: withdraw, payment, fee',
            ]);
        }

        return DB::transaction(function () use ($userId, $asset, $amount, $type, $idempotencyKey, $note) {
            $existing = WalletTransaction::query()
                ->where('idempotency_key', $idempotencyKey)
                ->lockForUpdate()
                ->first();
            if ($existing) {
                return $existing;
            }
            $wallet = $this->getOrCreateWallet($userId, $asset);
            $wallet = Wallet::query()
                ->whereKey($wallet->id)
                ->lockForUpdate()
                ->firstOrFail();
            if ($this->cmp((string)$wallet->balance, $amount) < 0) {
                throw ValidationException::withMessages([
                    'amount' => 'Insufficient funds',
                ]);
            }
            $wallet->balance = $this->sub((string)$wallet->balance, $amount);
            $wallet->save();
            return WalletTransaction::query()->create([
                'wallet_id'        => $wallet->id,
                'type'             => $type,
                'status'           => 'confirmed',
                'amount'           => $amount,
                'idempotency_key'  => $idempotencyKey,
                'confirmations'    => 0,
                'note'             => $note,
            ]);
        });
    }

    public function withdraw(
        int $userId,
        string $asset,
        string $amount,
        string $idempotencyKey,
        ?string $note = null
    ): WalletTransaction {
        return $this->debit($userId, $asset, $amount, 'withdraw', $idempotencyKey, $note);
    }

    public function chargeFee(
        int $userId,
        string $asset,
        string $amount,
        string $idempotencyKey,
        ?string $note = null
    ): WalletTransaction {
        return $this->debit($userId, $asset, $amount, 'fee', $idempotencyKey, $note);
    }

    public function updateDepositConfirmations(int $transactionId, int $confirmations): WalletTransaction
    {
        return DB::transaction(function () use ($transactionId, $confirmations) {
            $tx = WalletTransaction::query()
                ->whereKey($transactionId)
                ->lockForUpdate()
                ->firstOrFail();

            if ($tx->type !== 'deposit') {
                throw ValidationException::withMessages([
                    'transaction' => 'Transaction is not a deposit',
                ]);
            }

            $tx->confirmations = max((int)$tx->confirmations, $confirmations);
            $tx->save();

            return $tx;
        });
    }

    private function add(string $a, string $b): string
    {
        return bcadd($a, $b, 18);
    }

    private function sub(string $a, string $b): string
    {
        return bcsub($a, $b, 18);
    }

    private function cmp(string $a, string $b): int
    {
        return bccomp($a, $b, 18);
    }

    private function assertPositiveAmount(string $amount): void
    {
        if ($this->cmp($amount, '0') <= 0) {
            throw ValidationException::withMessages([
                'amount' => 'Amount must be greater than zero',
            ]);
        }
    }
}
