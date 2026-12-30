<?php

namespace App\Http\Controllers\Api\Customer;

use App\Http\Controllers\Controller;
use App\Models\MarketProduct;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CheckoutCapacityController extends Controller
{
    public function show(): JsonResponse
    {
        return response()->json([
            'data' => [
                'max_weight_grams' => $this->maksimal(),
                'normal_weight_grams' => (int) config('delivery.normal_weight_grams'),
                'weight_block_grams' => (int) config('delivery.weight_block_grams'),
                'weight_block_fee' => (int) config('delivery.weight_block_fee'),
            ],
        ]);
    }

    public function check(Request $request): JsonResponse
    {
        $data = $request->validate([
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.market_product_id' => ['required', 'integer', 'exists:market_products,market_product_id'],
            // Boleh desimal, maksimal 2 angka di belakang koma
            'items.*.quantity' => ['required', 'numeric', 'decimal:0,2', 'min:0.1', 'max:1000'],
        ]);

        $produk = MarketProduct::with('product')
            ->whereIn('market_product_id', array_column($data['items'], 'market_product_id'))
            ->get()
            ->keyBy('market_product_id');

        if ($produk->pluck('market_id')->unique()->count() > 1) {
            return response()->json([
                'error_code' => 'MIXED_MARKET',
                'message' => 'Produk dari pasar berbeda tidak bisa dibeli sekaligus.',
            ], 422);
        }

        // Jumlahkan dulu kalau produk yang sama dikirim lebih dari sekali
        $jumlahPerProduk = collect($data['items'])
            ->groupBy('market_product_id')
            ->map(fn($baris) => round((float) $baris->sum('quantity'), 2));

        foreach ($jumlahPerProduk as $id => $jumlah) {
            $item = $produk[$id];
            $sisa = $item->is_available ? (float) $item->stock : 0;

            if ($jumlah > $sisa) {
                return response()->json([
                    'error_code' => 'STOCK_NOT_ENOUGH',
                    'message' => "Stok {$item->product->name} tidak cukup, tersisa {$sisa}.",
                ], 422);
            }
        }

        $total = (int) round(collect($data['items'])->sum(
            fn(array $item) => $produk[$item['market_product_id']]->product->weight_grams * (float) $item['quantity']
        ));

        if ($total > $this->maksimal()) {
            return response()->json([
                'error_code' => 'CART_WEIGHT_EXCEEDED',
                'message' => 'Total berat belanjaan melebihi ' . ($this->maksimal() / 1000) . ' kg.',
            ], 422);
        }

        return response()->json(['data' => ['total_weight_grams' => $total]]);
    }

    private function maksimal(): int
    {
        return (int) config('delivery.max_weight_grams', 50000);
    }
}
