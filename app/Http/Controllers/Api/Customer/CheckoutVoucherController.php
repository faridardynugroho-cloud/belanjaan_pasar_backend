<?php

namespace App\Http\Controllers\Api\Customer;

use App\Http\Controllers\Controller;
use App\Models\MarketProduct;
use App\Services\VoucherService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CheckoutVoucherController extends Controller
{
    /** Voucher terbaik untuk produk yang sedang dipilih di keranjang. */
    public function __invoke(Request $request): JsonResponse
    {
        $data = $request->validate([
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.market_product_id' => ['required', 'integer', 'exists:market_products,market_product_id'],
            'items.*.quantity' => ['required', 'numeric', 'decimal:0,2', 'min:0.1', 'max:1000'],
            'delivery_fee' => ['required', 'numeric', 'min:0'],
        ]);

        $produk = MarketProduct::with('activeDiscount')
            ->whereIn('market_product_id', array_column($data['items'], 'market_product_id'))
            ->get()
            ->keyBy('market_product_id');

        // Harga diambil dari database, bukan dari HP
        $subtotal = collect($data['items'])->sum(
            fn (array $item) => round($produk[$item['market_product_id']]->infoHarga()['harga_akhir'] * (float) $item['quantity'])
        );

        return response()->json([
            'data' => VoucherService::rekomendasi($request->user(), (float) $subtotal, (float) $data['delivery_fee']),
        ]);
    }
}