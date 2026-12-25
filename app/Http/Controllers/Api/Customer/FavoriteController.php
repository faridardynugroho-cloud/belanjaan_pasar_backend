<?php

namespace App\Http\Controllers\Api\Customer;

use App\Http\Controllers\Controller;
use App\Models\Favorite;
use App\Models\Product;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FavoriteController extends Controller
{
    /** Daftar product_id favorit, terbaru dulu. */
    public function index(Request $request): JsonResponse
    {
        return response()->json([
            'data' => $request->user()->favorites()
                ->orderByDesc('favorite_id')
                ->pluck('product_id'),
        ]);
    }

    /** Produk favorit dengan harga dan stok di satu pasar. Favoritnya sendiri tidak terikat pasar. */
    public function products(Request $request): JsonResponse
    {
        $data = $request->validate([
            'market_id' => ['required', 'integer', 'exists:markets,market_id'],
        ]);

        /** @var FilesystemAdapter $disk */
        $disk = Storage::disk('public');

        $products = $request->user()->favoriteProducts()
            ->with([
                'category',
                'marketProducts' => fn($q) => $q->where('market_id', $data['market_id'])->with('activeDiscount'),
            ])
            ->orderByDesc('favorites.favorite_id')
            ->get();

        return response()->json([
            'data' => $products->map(function (Product $product) use ($disk) {
                $mp = $product->marketProducts->first();
                $dijual = $mp && $mp->is_available && $product->category->is_active;
                $harga = $dijual ? $mp->infoHarga() : null;

                return [
                    'product_id' => $product->product_id,
                    'market_product_id' => $dijual ? $mp->market_product_id : null,
                    'name' => $product->name,
                    'unit' => $product->unit,
                    'image_url' => $product->image ? $disk->url($product->image) : null,
                    'category_id' => $product->category_id,
                    'category_name' => $product->category->name,
                    'weight_grams' => (int) $product->weight_grams,
                    'rating_avg' => (float) $product->rating_avg,
                    'rating_count' => (int) $product->rating_count,
                    'is_available' => (bool) $dijual,
                    'stock' => $dijual ? (float) $mp->stock : 0,
                    'final_price' => $harga ? (float) $harga['harga_akhir'] : null,
                    'original_price' => $harga && $harga['harga_coret'] !== null ? (float) $harga['harga_coret'] : null,
                ];
            }),
        ]);
    }

    public function store(Request $request, int $product): JsonResponse
    {
        if (! Product::whereKey($product)->exists()) {
            return response()->json([
                'error_code' => 'PRODUCT_NOT_FOUND',
                'message' => 'Produk tidak ditemukan.',
            ], 404);
        }

        // insertOrIgnore + UNIQUE(user_id, product_id): aman walau dua request datang bersamaan
        Favorite::query()->insertOrIgnore([
            'user_id' => $request->user()->getKey(),
            'product_id' => $product,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return response()->json(['message' => 'Ditambahkan ke favorit.', 'product_id' => $product]);
    }

    public function destroy(Request $request, int $product): JsonResponse
    {
        $request->user()->favorites()->where('product_id', $product)->delete();

        return response()->json(['message' => 'Dihapus dari favorit.', 'product_id' => $product]);
    }
}
