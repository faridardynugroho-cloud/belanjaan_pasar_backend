<?php

namespace App\Http\Controllers\Api\Customer;

use App\Http\Controllers\Controller;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\MarketProduct;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CartController extends Controller
{
    /** Isi keranjang pada satu pasar, plus ringkasan keranjang di pasar lain. */
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'market_id' => ['required', 'integer', 'exists:markets,market_id'],
        ]);
        $marketId = (int) $data['market_id'];

        $carts = $request->user()->carts()->with('market')->withCount('items')->get();
        $aktif = $carts->firstWhere('market_id', $marketId);

        $items = $aktif
            ? $aktif->items()
                ->with(['marketProduct.product', 'marketProduct.activeDiscount'])
                ->orderBy('cart_item_id')
                ->get()
            : collect();

        return response()->json([
            'data' => [
                'market_id' => $marketId,
                'items' => $items->map(fn (CartItem $item) => $this->format($item))->values(),
                'other_carts' => $carts
                    ->filter(fn (Cart $cart) => (int) $cart->market_id !== $marketId && $cart->items_count > 0)
                    ->map(fn (Cart $cart) => [
                        'market_id' => (int) $cart->market_id,
                        'market_name' => $cart->market->name,
                        'item_count' => $cart->items_count,
                    ])
                    ->values(),
            ],
        ]);
    }

    /** Tambah produk. Pasar keranjang ditentukan dari produknya, jadi tidak mungkin tercampur. */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'market_product_id' => ['required', 'integer', 'exists:market_products,market_product_id'],
            'quantity' => ['required', 'numeric', 'decimal:0,2', 'min:0.1', 'max:1000'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        return DB::transaction(function () use ($request, $data) {
            $produk = MarketProduct::with('product')->findOrFail($data['market_product_id']);

            $cart = Cart::createOrFirst([
                'user_id' => $request->user()->getKey(),
                'market_id' => $produk->market_id,
            ]);
            // Kunci keranjang, supaya dua permintaan bersamaan tidak melewati stok
            Cart::whereKey($cart->getKey())->lockForUpdate()->first();

            $item = $cart->items()->firstOrNew(['market_product_id' => $produk->getKey()]);
            $jumlah = round((float) $item->quantity + (float) $data['quantity'], 2);

            if ($gagal = $this->cekStok($produk, $jumlah)) {
                return $gagal;
            }

            $item->quantity = $jumlah;
            // Catatan baru menimpa; kalau kosong, catatan lama dipertahankan
            if (filled($data['note'] ?? null)) {
                $item->note = $data['note'];
            }
            $baru = ! $item->exists;
            $item->save();

            return response()->json(['data' => $this->format($item)], $baru ? 201 : 200);
        });
    }

    /** Ubah jumlah dan/atau catatan. Catatan kosong = hapus catatan. */
    public function update(Request $request, int $item): JsonResponse
    {
        $data = $request->validate([
            'quantity' => ['sometimes', 'required', 'numeric', 'decimal:0,2', 'min:0.1', 'max:1000'],
            'note' => ['sometimes', 'nullable', 'string', 'max:255'],
        ]);

        $baris = $this->milikUser($request, $item);

        if (isset($data['quantity'])) {
            $jumlah = (float) $data['quantity'];

            // Mengurangi selalu boleh, walaupun stok sudah turun
            if ($jumlah > (float) $baris->quantity && $gagal = $this->cekStok($baris->marketProduct, $jumlah)) {
                return $gagal;
            }
            $baris->quantity = $jumlah;
        }

        if (array_key_exists('note', $data)) {
            $baris->note = $data['note'];
        }

        $baris->save();

        return response()->json(['data' => $this->format($baris)]);
    }

    public function destroy(Request $request, int $item): JsonResponse
    {
        $this->milikUser($request, $item)->delete();

        return response()->json(['message' => 'Produk dihapus dari keranjang.']);
    }

    /** Item milik customer lain dianggap tidak ada (404). */
    private function milikUser(Request $request, int $id): CartItem
    {
        return CartItem::whereHas('cart', fn ($q) => $q->where('user_id', $request->user()->getKey()))
            ->findOrFail($id);
    }

    private function cekStok(MarketProduct $produk, float $jumlah): ?JsonResponse
    {
        $sisa = $produk->is_available ? (float) $produk->stock : 0;

        if ($jumlah <= $sisa) {
            return null;
        }

        return response()->json([
            'error_code' => 'STOCK_NOT_ENOUGH',
            'message' => "Stok {$produk->product->name} tidak cukup, tersisa {$sisa}.",
        ], 422);
    }

    private function format(CartItem $item): array
    {
        $produk = $item->marketProduct;

        return [
            'cart_item_id' => $item->getKey(),
            'market_product_id' => $produk->getKey(),
            'product_id' => $produk->product_id,
            'name' => $produk->product->name,
            'unit' => $produk->product->unit,
            'weight_grams' => (int) $produk->product->weight_grams,
            'price' => $produk->infoHarga()['harga_akhir'],
            'quantity' => (float) $item->quantity,
            'note' => $item->note,
            'stock' => (float) $produk->stock,
            'is_available' => $produk->is_available,
        ];
    }
}