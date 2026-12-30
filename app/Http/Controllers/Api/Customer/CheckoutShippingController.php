<?php

namespace App\Http\Controllers\Api\Customer;

use App\Http\Controllers\Controller;
use App\Models\MarketProduct;
use App\Services\FeeCalculator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CheckoutShippingController extends Controller
{
    public function __invoke(Request $request, FeeCalculator $calculator): JsonResponse
    {
        $data = $request->validate([
            'address_id' => ['required', 'integer'],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.market_product_id' => ['required', 'integer', 'exists:market_products,market_product_id'],
            'items.*.quantity' => ['required', 'numeric', 'decimal:0,2', 'min:0.1', 'max:1000'],
        ]);

        $alamat = $request->user()->addresses()->whereKey($data['address_id'])->first();

        if (! $alamat || $alamat->distance_km === null) {
            return $this->gagal('ADDRESS_INVALID', 'Alamat belum punya jarak ke pasar. Simpan ulang alamatnya.');
        }

        if ((float) $alamat->distance_km > (float) config('delivery.max_distance_km')) {
            return $this->gagal('OUT_OF_COVERAGE', 'Alamat di luar jangkauan pengantaran.');
        }

        $produk = MarketProduct::with('product')
            ->whereIn('market_product_id', array_column($data['items'], 'market_product_id'))
            ->get()
            ->keyBy('market_product_id');

        $berat = (int) round(collect($data['items'])->sum(
            fn (array $item) => $produk[$item['market_product_id']]->product->weight_grams * (float) $item['quantity']
        ));

        $hasil = $calculator->calculate((float) $alamat->distance_km, $berat);

        return response()->json(['data' => [
            'billed_distance_km' => $hasil['billed_distance_km'],
            'base_distance_km' => (int) config('delivery.base_distance_km'),
            'weight_fee' => $hasil['weight_fee'],
            'total_fee' => $hasil['total_fee'],
        ]]);
    }

    private function gagal(string $kode, string $pesan): JsonResponse
    {
        return response()->json(['error_code' => $kode, 'message' => $pesan], 422);
    }
}