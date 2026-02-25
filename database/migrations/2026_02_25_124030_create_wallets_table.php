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
        Schema::create('wallets', function (Blueprint $table) {
            $table->id();
            // Если у тебя стандартная таблица users
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('asset', 16); // BTC, ETH, USDT
            $table->decimal('balance', 36, 18)->default(0);
            $table->timestamps();
            // Один кошелек на пользователя для одного актива
            $table->unique(['user_id', 'asset']);
            $table->index('asset');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('wallets');
    }
};
