<?php

use App\Http\Middleware\CegahRequestGanda;
use App\Http\Resources\Marketplace\CatalogProductResource;
use App\Models\Category;
use App\Models\Market;
use App\Models\MarketProduct;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Illuminate\Http\Request;

beforeEach(function () {
    $this->withoutMiddleware(CegahRequestGanda::class);
    $this->actingAs(User::factory()->create(), 'sanctum');
});

function terjualProduk(): MarketProduct
{
    $category = Category::create(['name' => 'Kategori ' . fake()->unique()->word(), 'is_active' => true]);
    $product = Product::create([
        'category_id' => $category->category_id,
        'name' => 'Produk ' . fake()->unique()->word(),
        'unit' => 'kg',
        'weight_grams' => 1000,
    ]);

    return MarketProduct::create([
        'market_id' => Market::factory()->create()->market_id,
        'product_id' => $product->product_id,
        'price' => 10000,
        'stock' => 10,
        'is_available' => true,
    ]);
}

function terjualOrder(MarketProduct $mp, float $jumlah, string $status): void
{
    $order = Order::create([
        'user_id' => User::factory()->create()->getKey(),
        'market_id' => $mp->market_id,
        'order_number' => 'ORD-' . fake()->unique()->numerify('########'),
        'recipient_name' => 'Budi',
        'recipient_phone' => '08123456789',
        'shipping_address' => 'Jl. Tes',
        'shipping_latitude' => -6.2,
        'shipping_longitude' => 106.8,
        'status' => $status,
    ]);

    $order->items()->create([
        'market_product_id' => $mp->market_product_id,
        'product_name' => $mp->product->name,
        'unit' => 'kg',
        'quantity' => $jumlah,
        'unit_price' => 10000,
        'subtotal' => 10000 * $jumlah,
    ]);
}

function terjualDetail(MarketProduct $mp)
{
    return test()->getJson('/api/customer/catalog/products/' . $mp->market_product_id);
}

it('bernilai nol kalau belum pernah dibeli', function () {
    terjualDetail(terjualProduk())->assertOk()->assertJsonPath('data.sold_count', 0);
});

it('menjumlahkan semua pesanan yang sudah dibayar, termasuk desimal', function () {
    $mp = terjualProduk();

    foreach (['paid', 'processing', 'ready_for_delivery', 'on_delivery', 'completed'] as $status) {
        terjualOrder($mp, 1.5, $status);
    }

    terjualDetail($mp)->assertJsonPath('data.sold_count', 7.5);
});

it('tidak menghitung pesanan belum dibayar atau dibatalkan', function () {
    $mp = terjualProduk();
    terjualOrder($mp, 2, 'completed');
    terjualOrder($mp, 5, 'pending_payment');
    terjualOrder($mp, 5, 'cancelled');

    terjualDetail($mp)->assertJsonPath('data.sold_count', 2);
});

it('tidak mencampur penjualan produk lain', function () {
    $mp = terjualProduk();
    terjualOrder(terjualProduk(), 4, 'completed');

    terjualDetail($mp)->assertJsonPath('data.sold_count', 0);
});

it('tidak mengirim sold_count di luar halaman detail', function () {
    $mp = terjualProduk()->load(['product.category', 'market', 'activeDiscount']);

    // Request tanpa rute detail, sama seperti di daftar katalog
    $data = CatalogProductResource::make($mp)->resolve(Request::create('/'));

    expect($data)->not->toHaveKey('sold_count');
});