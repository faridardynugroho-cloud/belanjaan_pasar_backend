<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserNotification extends Model
{
    public const CATEGORY_ORDER = 'order';

    public const CATEGORY_PROMO = 'promo';

    public const CATEGORY_STORE = 'store';

    protected $table = 'notifications';

    protected $primaryKey = 'notification_id';

    protected $fillable = [
        'user_id',
        'category',
        'title',
        'body',
        'order_id',
        'shopping_request_id',
        'market_product_id',
        'read_at',
    ];

    protected function casts(): array
    {
        return ['read_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'user_id');
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'order_id', 'order_id');
    }

    public function shoppingRequest(): BelongsTo
    {
        return $this->belongsTo(ShoppingRequest::class, 'shopping_request_id', 'shopping_request_id');
    }

    public function marketProduct(): BelongsTo
    {
        return $this->belongsTo(MarketProduct::class, 'market_product_id', 'market_product_id');
    }
}