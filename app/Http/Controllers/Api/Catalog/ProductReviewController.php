<?php

namespace App\Http\Controllers\Api\Catalog;

use App\Http\Controllers\Controller;
use App\Http\Resources\Marketplace\ProductReviewResource;
use App\Models\MarketProduct;
use App\Models\ProductReview;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ProductReviewController extends Controller
{
    public function index(Request $request, MarketProduct $marketProduct): AnonymousResourceCollection
    {
        $data = $request->validate([
            'rating' => ['nullable', 'integer', 'between:1,5'],
            'per_page' => ['nullable', 'integer', 'between:1,50'],
        ]);

        $productId = $marketProduct->product_id;

        $reviews = ProductReview::query()
            ->visible()
            ->where('product_id', $productId)
            ->when($data['rating'] ?? null, fn ($q, $rating) => $q->where('rating', $rating))
            ->with('user:user_id,name')
            ->latest()
            ->paginate((int) ($data['per_page'] ?? 10))
            ->withQueryString();

        return ProductReviewResource::collection($reviews)->additional([
            'summary' => $this->ringkasan($productId),
        ]);
    }

    /**
     * Ringkasan dihitung dari semua review yang tampil, tidak terpengaruh filter bintang,
     * supaya grafik distribusi di aplikasi selalu utuh.
     *
     * @return array<string, mixed>
     */
    private function ringkasan(int $productId): array
    {
        $perBintang = ProductReview::query()
            ->visible()
            ->where('product_id', $productId)
            ->selectRaw('rating, COUNT(*) as total')
            ->groupBy('rating')
            ->pluck('total', 'rating');

        $distribusi = [];
        $jumlah = 0;
        $jumlahBintang = 0;

        foreach ([5, 4, 3, 2, 1] as $bintang) {
            $total = (int) ($perBintang[$bintang] ?? 0);
            $distribusi[(string) $bintang] = $total;
            $jumlah += $total;
            $jumlahBintang += $total * $bintang;
        }

        return [
            'rating_avg' => $jumlah > 0 ? round($jumlahBintang / $jumlah, 1) : 0.0,
            'rating_count' => $jumlah,
            'distribution' => $distribusi,
        ];
    }
}