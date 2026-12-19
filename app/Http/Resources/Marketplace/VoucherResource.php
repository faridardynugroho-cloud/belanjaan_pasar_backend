<?php

namespace App\Http\Resources\Marketplace;

use App\Models\Voucher;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Voucher */
class VoucherResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $terpakai = $this->user_vouchers_count ?? $this->userVouchers()->dihitung()->count();

        return [
            'voucher_id' => $this->voucher_id,
            'name' => $this->name,
            'description' => $this->description,
            'applies_to' => $this->applies_to,          // subtotal = potongan, delivery_fee = gratis ongkir
            'type' => $this->type,
            'value' => (float) $this->value,
            'max_discount' => $this->max_discount !== null ? (float) $this->max_discount : null,
            'min_purchase' => (float) $this->min_purchase,
            'points_cost' => $this->points_cost,
            'per_user_limit' => $this->per_user_limit,
            'limit_reached' => isset($this->ditukar_saya_count)
                && $this->ditukar_saya_count >= $this->per_user_limit,
            'valid_until' => $this->ends_at->timezone(config('poin.timezone'))->toDateString(),
            'quota_left' => $this->quota === null ? null : max(0, $this->quota - $terpakai),
        ];
    }
}
