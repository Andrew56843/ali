<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('wallet_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('wallet_id')->constrained('wallets')->cascadeOnDelete();
            // deposit | withdraw | fee
            $table->string('type', 20);
            // pending | confirmed | failed
            $table->string('status', 20)->default('pending');
            // Всегда положительное число; направление задается type/status логикой
            $table->decimal('amount', 36, 18);
            // Для защиты от повторного запроса на списание
            $table->string('idempotency_key', 100)->nullable();
            // txid блокчейн-транзакции (для депозитов/выводов)
            $table->string('blockchain_txid', 191)->nullable();
            // Кол-во подтверждений сети (актуально для депозитов)
            $table->unsignedInteger('confirmations')->default(0);
            // Произвольный комментарий/причина ошибки (необязательно, но удобно)
            $table->string('note')->nullable();
            $table->timestamps();
            $table->index(['wallet_id', 'status']);
            $table->index('blockchain_txid');
            $table->unique('idempotency_key'); // nullable, но уникален если указан
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('wallet_transactions');
    }
};
