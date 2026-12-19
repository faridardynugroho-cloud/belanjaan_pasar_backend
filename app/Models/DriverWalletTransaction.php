<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DriverWalletTransaction extends Model
{
    protected $primaryKey = 'driver_wallet_transaction_id';

    protected $fillable = [
        'driver_wallet_id',
        'tx_id',
        'idempotency_key',
        'title',
        'amount',
        'kind',
        'status',
        'method',
        'va_number',
        'qris_string',
        'bank_id',
        'account_number',
        'owner_name',
        'note',
        'expires_at',
        'paid_at',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'expires_at' => 'datetime',
            'paid_at' => 'datetime',
        ];
    }

    public function wallet(): BelongsTo
    {
        return $this->belongsTo(DriverWallet::class, 'driver_wallet_id', 'driver_wallet_id');
    }
}
