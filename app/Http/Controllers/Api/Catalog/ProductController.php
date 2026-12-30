<?php

namespace App\Http\Controllers\Api\Catalog;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Catalog\ProductIndexRequest;
use App\Http\Resources\Marketplace\CatalogProductResource;
use App\Services\CatalogMarketResolver;
use App\Models\MarketProduct;
use App\Models\Order;
use Illuminate\Http\JsonResponse;

class ProductController extends Controller
{
    public function index(ProductIndexRequest $request, CatalogMarketResolver $resolver): JsonResponse|CatalogProductResource|\Illuminate\Http\Resources\Json\AnonymousResourceCollection
    {
        $data = $request->validated();

        // Pasar ditentukan MarketLocator: otomatis kalau satu, customer memilih kalau lebih dari satu.
        $picked = $resolver->resolve(
            (float) $data['latitude'],
            (float) $data['longitude'],
            isset($data['market_id']) ? (int) $data['market_id'] : null,
        );
        $market = $picked['market'];

        $products = MarketProduct::query()
            ->where('market_id', $market->market_id)
            ->where('is_available', true)
            ->orderByRaw('stock <= 0')
            ->whereHas('product', function ($q) use ($data) {
                $q->whereHas('category', fn($c) => $c->active())
                    ->when($data['category_id'] ?? null, fn($q, $id) => $q->where('category_id', $id))
                    ->when($data['search'] ?? null, fn($q, $s) => $q->where('name', 'like', '%' . $s . '%'));
            })
            ->with(['product.category', 'market', 'activeDiscount'])
            ->withSum(['orderItems as sold_count' => function ($q) {
                $q->whereHas('order', fn($o) => $o->whereNotIn('status', [
                    Order::STATUS_PENDING_PAYMENT,
                    Order::STATUS_CANCELLED,
                ]));
            }], 'quantity')
            ->orderBy('market_product_id')
            ->paginate((int) ($data['per_page'] ?? 15))
            ->withQueryString();

        return CatalogProductResource::collection($products)->additional([
            'market' => $resolver->summary($picked),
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
