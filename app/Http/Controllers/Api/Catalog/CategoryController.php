<?php

namespace App\Http\Controllers\Api\Catalog;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Catalog\CategoryIndexRequest;
use App\Models\Category;
use App\Models\Market;
use Illuminate\Http\JsonResponse;

class CategoryController extends Controller
{
       public function index(CategoryIndexRequest $request): JsonResponse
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

        $market = Market::query()
            ->active()
            ->nearestTo((float) $data['latitude'], (float) $data['longitude'])
            ->first();

        if (! $market) {
            return response()->json([
                'message' => 'Belum ada pasar aktif yang bisa melayani lokasi ini.',
            ], 404);
        }

        // Produk yang benar-benar bisa dibeli di pasar terdekat (sama dengan syarat di katalog produk).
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
            'market' => [
                'market_id' => $market->market_id,
                'name' => $market->name,
                'distance_km' => round((float) $market->distance_km, 2),
            ],
        ]);
    }
}