<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VoucherUsage extends Model
{
    public const STATUS_APPLIED = 'applied';

    public const STATUS_RELEASED = 'released';

    protected $primaryKey = 'voucher_usage_id';

    protected $fillable = [
        'voucher_id',
        'user_voucher_id',
        'user_id',
        'order_id',
        'discount_amount',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'discount_amount' => 'decimal:2',
        ];
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class, 'voucher_id', 'voucher_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'user_id');
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'order_id', 'order_id');
    }
    public function userVoucher(): BelongsTo
    {
        return $this->belongsTo(UserVoucher::class, 'user_voucher_id', 'user_voucher_id');
    }
}
