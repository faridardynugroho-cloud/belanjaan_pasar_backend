<?php

namespace App\Http\Resources\Marketplace;

use App\Models\MarketProduct;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

/** @mixin MarketProduct */
class CatalogProductResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var FilesystemAdapter $disk */
        $disk = Storage::disk('public');

        $harga = $this->infoHarga();
        $product = $this->product;

        return [
            'market_product_id' => $this->market_product_id,
            'product_id' => $product->product_id,
            'name' => $product->name,
            'unit' => $product->unit,
            'weight_grams' => $product->weight_grams,
            'live_weight_grams' => $product->live_weight_grams,
            'image_url' => $product->image ? $disk->url($product->image) : null,
            'category' => [
                'category_id' => $product->category->category_id,
                'name' => $product->category->name,
            ],
            'market' => [
                'market_id' => $this->market->market_id,
                'name' => $this->market->name,
            ],
            'final_price' => (float) $harga['harga_akhir'],
            'original_price' => $harga['harga_coret'] !== null ? (float) $harga['harga_coret'] : null,
            'discount_amount' => (float) $harga['hemat'],
            'discount_percent' => $harga['persen'],
            'rating_avg' => (float) $product->rating_avg,
            'rating_count' => $product->rating_count,
            'stock' => (float) $this->stock,
            'sold_count' => $this->when(
                $request->routeIs('catalog.products.index', 'catalog.products.show'),
                fn() => $request->routeIs('catalog.products.index')
                    ? (float) $this->sold_count
                    : $this->jumlahTerjual(),
            ),
            $this->mergeWhen($request->routeIs('catalog.products.show'), [
                'description' => $product->description,
                'discount_ends_at' => $this->activeDiscount?->ends_at?->toIso8601String(),
            ]),
        ];
    }
}
