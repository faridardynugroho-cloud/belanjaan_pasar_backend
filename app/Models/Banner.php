<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class Banner extends Model
{
    public const TARGET_PRODUCT = 'product';

    public const TARGET_CATEGORY = 'category';

    public const TARGET_URL = 'url';

    public const TARGET_NONE = 'none';

    protected $primaryKey = 'banner_id';

    protected $fillable = [
        'title',
        'image',
        'target_type',
        'target_value',
        'sort_order',
        'is_active',
        'start_at',
        'end_at',
    ];

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'is_active' => 'boolean',
            'start_at' => 'datetime',
            'end_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        // Hapus file gambar ikut record-nya.
        static::deleted(function (Banner $banner) {
            if ($banner->image) {
                Storage::disk('public')->delete($banner->image);
            }
        });
    }

    /** Banner yang sedang tayang: aktif dan di dalam jadwal (jadwal kosong = tanpa batas). */
    public function scopeTayang(Builder $query): Builder
    {
        return $query
            ->where('is_active', true)
            ->where(fn (Builder $q) => $q->whereNull('start_at')->orWhere('start_at', '<=', now()))
            ->where(fn (Builder $q) => $q->whereNull('end_at')->orWhere('end_at', '>=', now()));
    }

    /** Status untuk tampilan admin. */
    public function statusTayang(): string
    {
        if (! $this->is_active) {
            return 'Nonaktif';
        }
        if ($this->start_at && $this->start_at->isFuture()) {
            return 'Terjadwal';
        }
        if ($this->end_at && $this->end_at->isPast()) {
            return 'Berakhir';
        }

        return 'Tayang';
    }
}