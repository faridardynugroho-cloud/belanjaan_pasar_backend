<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DailyCheckin extends Model
{
    protected $primaryKey = 'daily_checkin_id';

    protected $fillable = ['user_id', 'claim_date', 'cycle_day', 'points'];

    protected function casts(): array
    {
        return [
            'claim_date' => 'date',
            'cycle_day' => 'integer',
            'points' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'user_id');
    }
}