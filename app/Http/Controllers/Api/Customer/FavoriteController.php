<?php

namespace App\Http\Controllers\Api\Customer;

use App\Http\Controllers\Controller;
use App\Models\Favorite;
use App\Models\Product;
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