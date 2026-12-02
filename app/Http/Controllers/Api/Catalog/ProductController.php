<?php

namespace App\Http\Controllers\Api\Catalog;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Catalog\ProductIndexRequest;
use App\Http\Resources\CatalogProductResource;
use App\Models\Market;
use App\Models\MarketProduct;
use Illuminate\Http\JsonResponse;

class ProductController extends Controller
{
    public function index(ProductIndexRequest $request): JsonResponse|CatalogProductResource|\Illuminate\Http\Resources\Json\AnonymousResourceCollection
    {
        $data = $request->validated();

        $market = Market::query()
            ->active()
            ->nearestTo((float) $data['latitude'], (float) $data['longitude'])
            ->first();

        if (! $market) {
            return response()->json([
                'message' => 'Belum ada pasar aktif yang bisa melayani lokasi ini.',
            ], 404);
        }

        $products = MarketProduct::query()
            ->where('market_id', $market->market_id)
            ->available()
            ->whereHas('product', function ($q) use ($data) {
                $q->whereHas('category', fn ($c) => $c->active())
                    ->when($data['category_id'] ?? null, fn ($q, $id) => $q->where('category_id', $id))
                    ->when($data['search'] ?? null, fn ($q, $s) => $q->where('name', 'like', '%'.$s.'%'));
            })
            ->with(['product.category', 'market', 'activeDiscount'])
            ->orderBy('market_product_id')
            ->paginate((int) ($data['per_page'] ?? 15))
            ->withQueryString();

        return CatalogProductResource::collection($products)->additional([
            'market' => [
                'market_id' => $market->market_id,
                'name' => $market->name,
                'distance_km' => round((float) $market->distance_km, 2),
            ],
        ]);
    }

    public function show(MarketProduct $marketProduct): CatalogProductResource
    {
        $marketProduct->load(['product.category', 'market', 'activeDiscount']);

        abort_unless(
            $marketProduct->is_available
                && $marketProduct->market->is_active
                && $marketProduct->product->category->is_active,
            404,
        );

        return CatalogProductResource::make($marketProduct);
    }
}