<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class UserVoucher extends Model
{
    public const STATUS_AKTIF = 'aktif';

    public const STATUS_TERPAKAI = 'terpakai';

    public const STATUS_KEDALUWARSA = 'kedaluwarsa';

    protected $primaryKey = 'user_voucher_id';

    protected $fillable = ['user_id', 'voucher_id', 'points_spent', 'redeemed_at', 'expires_at', 'used_at'];

    protected static function booted(): void
    {
        static::creating(function (UserVoucher $klaim) {
            $klaim->expires_at ??= $klaim->voucher->ends_at;
        });
    }

    protected function casts(): array
    {
        return [
            'points_spent' => 'integer',
            'redeemed_at' => 'datetime',
            'expires_at' => 'datetime',
            'used_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'user_id');
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class, 'voucher_id', 'voucher_id');
    }

    public function usages(): HasMany
    {
        return $this->hasMany(VoucherUsage::class, 'user_voucher_id', 'user_voucher_id');
    }

    /** Status diturunkan, tidak disimpan: terpakai > kedaluwarsa > aktif. */
    public function status(): string
    {
        if ($this->used_at !== null) {
            return self::STATUS_TERPAKAI;
        }

        return ! $this->expires_at || $this->expires_at->isPast() ? self::STATUS_KEDALUWARSA : self::STATUS_AKTIF;
    }

    public function scopeAktif(Builder $query): Builder
    {
        return $query->whereNull('used_at')->where('expires_at', '>=', now());
    }

    public function scopeDihitung(Builder $query): Builder
    {
        return $query->where(fn(Builder $q) => $q
            ->whereNotNull('used_at')
            ->orWhere('expires_at', '>=', now()));
    }
}
