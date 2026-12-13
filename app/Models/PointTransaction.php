<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PointTransaction extends Model
{
    public const TYPE_DAILY_CHECKIN = 'daily_checkin';

    public const TYPE_VOUCHER_REDEEM = 'voucher_redeem';

    public const TYPE_REVIEW_REWARD = 'review_reward';

    public const TYPE_REFUND = 'refund';

    public const TYPE_ADJUSTMENT = 'adjustment';

    protected $primaryKey = 'point_transaction_id';

    protected $fillable = ['user_id', 'type', 'product_review_id', 'amount', 'balance_after', 'note'];

    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'balance_after' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'user_id');
    }
    public function productReview(): BelongsTo
    {
        return $this->belongsTo(ProductReview::class, 'product_review_id', 'product_review_id');
    }
}
