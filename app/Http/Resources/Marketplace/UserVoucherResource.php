<?php

namespace App\Http\Resources\Marketplace;

use App\Models\UserVoucher;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin UserVoucher */
class UserVoucherResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'user_voucher_id' => $this->user_voucher_id,
            'voucher_id' => $this->voucher_id,
            'status' => $this->status(),                 // aktif | terpakai | kedaluwarsa
            'points_spent' => $this->points_spent,
            'redeemed_at' => $this->redeemed_at->toIso8601String(),
            'used_at' => $this->used_at?->toIso8601String(),
            'voucher' => $this->whenLoaded('voucher', fn() => [
                ...(new VoucherResource($this->voucher))->toArray($request),
                'valid_until' => ($this->expires_at ?? $this->redeemed_at)->timezone(config('poin.timezone'))->toDateString(),
            ]),
        ];
    }
}
