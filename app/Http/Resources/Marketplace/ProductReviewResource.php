<?php

namespace App\Http\Resources\Marketplace;

use App\Models\ProductReview;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Str;

/** @mixin ProductReview */
class ProductReviewResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'product_review_id' => $this->product_review_id,
            'rating' => $this->rating,
            'comment' => $this->comment,
            'reviewer_name' => $this->samarkanNama($this->user?->name),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }

    // Nama pelanggan tidak ditampilkan utuh demi privasi: "Budi Santoso" jadi "Budi S."
    private function samarkanNama(?string $nama): string
    {
        $bagian = preg_split('/\s+/', trim((string) $nama), -1, PREG_SPLIT_NO_EMPTY);

        if (empty($bagian)) {
            return 'Pelanggan';
        }

        if (count($bagian) === 1) {
            return Str::title($bagian[0]);
        }

        return Str::title($bagian[0]) . ' ' . Str::upper(Str::substr($bagian[1], 0, 1)) . '.';
    }
}