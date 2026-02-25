<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WalletTransaction extends Model
{
    protected $fillable = [
        'wallet_id',
        'type',
        'status',
        'amount',
        'idempotency_key',
        'blockchain_txid',
        'confirmations',
        'note',
    ];

    protected $casts = [
        'amount' => 'decimal:18',
        'confirmations' => 'integer',
    ];

    public function wallet(): BelongsTo
    {
        return $this->belongsTo(Wallet::class);
    }
}
