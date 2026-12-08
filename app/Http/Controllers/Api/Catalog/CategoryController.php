<?php

namespace App\Http\Controllers\Api\Catalog;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Catalog\CategoryIndexRequest;
use App\Models\Category;
use App\Services\CatalogMarketResolver;
use Illuminate\Http\JsonResponse;

class CategoryController extends Controller
{
    public function index(CategoryIndexRequest $request, CatalogMarketResolver $resolver): JsonResponse
    {
        $data = $request->validated();

        // Tanpa koordinat: semua kategori aktif (perilaku lama).
        if (! isset($data['latitude'])) {
            $categories = Category::query()
                ->active()
                ->orderBy('name')
                ->get(['category_id', 'name', 'description']);

            return response()->json(['data' => $categories]);
        }

        // Pasar ditentukan MarketLocator: otomatis kalau satu, customer memilih kalau lebih dari satu.
        $picked = $resolver->resolve(
            (float) $data['latitude'],
            (float) $data['longitude'],
            isset($data['market_id']) ? (int) $data['market_id'] : null,
        );
        $market = $picked['market'];

        // Produk yang benar-benar bisa dibeli di pasar terpilih (sama dengan syarat di katalog produk).
        $tersedia = fn ($query) => $query->whereHas(
            'marketProducts',
            fn ($mp) => $mp->where('market_id', $market->market_id)->available(),
        );

        $categories = Category::query()
            ->select(['category_id', 'name', 'description'])
            ->active()
            ->whereHas('products', $tersedia)
            ->withCount(['products as products_count' => $tersedia])
            ->orderBy('name')
            ->get()
            ->map(fn (Category $category) => [
                'category_id' => $category->category_id,
                'name' => $category->name,
                'description' => $category->description,
                'products_count' => (int) $category->products_count,
            ]);

        return response()->json([
            'data' => $categories,
            'market' => $resolver->summary($picked),
        ]);
    }
}