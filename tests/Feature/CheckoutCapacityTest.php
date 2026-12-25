<?php

use App\Models\Category;
use App\Models\Market;
use App\Models\MarketProduct;
use App\Models\Product;
use App\Models\User;

beforeEach(function () {
    // Batas dikunci di tes, supaya tidak ikut berubah kalau config diubah
    config(['delivery.max_weight_grams' => 50000]);
});

/* ---------- Helper ---------- */

function checkoutLogin(): void
{
    test()->actingAs(User::factory()->create(), 'sanctum');
}

function checkoutProduk(int $beratGram = 1000, float $stok = 100, bool $tersedia = true, ?Market $market = null): MarketProduct
{
    $market ??= Market::first() ?? Market::factory()->create();
    $category = Category::create(['name' => 'Kategori ' . fake()->unique()->word(), 'is_active' => true]);

    $product = Product::create([
        'category_id' => $category->category_id,
        'name' => 'Produk ' . fake()->unique()->word(),
        'unit' => 'kg',
        'weight_grams' => $beratGram,
    ]);

    return MarketProduct::create([
        'market_id' => $market->market_id,
        'product_id' => $product->product_id,
        'price' => 10000,
        'stock' => $stok,
        'is_available' => $tersedia,
    ]);
}

function checkoutItem(MarketProduct $mp, float $jumlah): array
{
    return ['market_product_id' => $mp->market_product_id, 'quantity' => $jumlah];
}

function checkoutCek(array $items)
{
    return test()->postJson('/api/customer/checkout/capacity', ['items' => $items]);
}

/* ---------- Akses dan batas ---------- */

it('menolak tamu yang belum login', function () {
    $this->getJson('/api/customer/checkout/capacity')->assertUnauthorized();
    checkoutCek([])->assertUnauthorized();
});

it('mengirim batas berat dari config', function () {
    checkoutLogin();
    config(['delivery.max_weight_grams' => 30000]);

    $this->getJson('/api/customer/checkout/capacity')
        ->assertOk()
        ->assertJsonPath('data.max_weight_grams', 30000);
});

/* ---------- Berat ---------- */

it('menghitung total berat dari database', function () {
    checkoutLogin();
    $ayam = checkoutProduk(1200);
    $beras = checkoutProduk(5000);

    checkoutCek([checkoutItem($ayam, 2), checkoutItem($beras, 3)])
        ->assertOk()
        ->assertJsonPath('data.total_weight_grams', 17400);
});

it('menerima berat yang pas di batas', function () {
    checkoutLogin();
    $beras = checkoutProduk(5000);

    checkoutCek([checkoutItem($beras, 10)])
        ->assertOk()
        ->assertJsonPath('data.total_weight_grams', 50000);
});

it('menolak berat di atas batas', function () {
    checkoutLogin();
    $beras = checkoutProduk(5000);
    $cabai = checkoutProduk(1);

    checkoutCek([checkoutItem($beras, 10), checkoutItem($cabai, 1)])
        ->assertUnprocessable()
        ->assertJsonPath('error_code', 'CART_WEIGHT_EXCEEDED');
});

/* ---------- Stok ---------- */

it('menerima jumlah yang sama dengan stok', function () {
    checkoutLogin();
    $ayam = checkoutProduk(stok: 3);

    checkoutCek([checkoutItem($ayam, 3)])->assertOk();
});

it('menolak jumlah di atas stok', function () {
    checkoutLogin();
    $ayam = checkoutProduk(stok: 3);

    checkoutCek([checkoutItem($ayam, 4)])
        ->assertUnprocessable()
        ->assertJsonPath('error_code', 'STOCK_NOT_ENOUGH');
});

it('menjumlahkan baris produk yang sama sebelum mengecek stok', function () {
    checkoutLogin();
    $ayam = checkoutProduk(stok: 3);

    checkoutCek([checkoutItem($ayam, 2), checkoutItem($ayam, 2)])
        ->assertUnprocessable()
        ->assertJsonPath('error_code', 'STOCK_NOT_ENOUGH');
});

it('menganggap stok nol untuk produk yang tidak tersedia', function () {
    checkoutLogin();
    $ayam = checkoutProduk(tersedia: false);

    checkoutCek([checkoutItem($ayam, 1)])
        ->assertUnprocessable()
        ->assertJsonPath('error_code', 'STOCK_NOT_ENOUGH');
});

/* ---------- Lain-lain ---------- */

it('boleh mengecek berulang tanpa dianggap request ganda', function () {
    checkoutLogin();
    $items = [checkoutItem(checkoutProduk(), 1)];

    checkoutCek($items)->assertOk();
    checkoutCek($items)->assertOk();
});

it('menghitung berat untuk jumlah desimal', function () {
    checkoutLogin();
    $beras = checkoutProduk(1000);

    checkoutCek([checkoutItem($beras, 1.5)])
        ->assertOk()
        ->assertJsonPath('data.total_weight_grams', 1500);
});

it('membandingkan jumlah desimal dengan stok', function () {
    checkoutLogin();
    $cabai = checkoutProduk(stok: 2.5);

    checkoutCek([checkoutItem($cabai, 2.5)])->assertOk();
    checkoutCek([checkoutItem($cabai, 2.51)])
        ->assertUnprocessable()
        ->assertJsonPath('error_code', 'STOCK_NOT_ENOUGH');
});

it('menolak produk dari pasar yang berbeda', function () {
    checkoutLogin();
    $ayam = checkoutProduk();
    $telur = checkoutProduk(market: Market::factory()->create());

    checkoutCek([checkoutItem($ayam, 1), checkoutItem($telur, 1)])
        ->assertUnprocessable()
        ->assertJsonPath('error_code', 'MIXED_MARKET');
});

it('memvalidasi isi request', function (array $items, string $kolom) {
    checkoutLogin();

    checkoutCek($items)->assertUnprocessable()->assertJsonValidationErrors($kolom);
})->with([
    'keranjang kosong' => [[], 'items'],
    'produk tidak ada' => [[['market_product_id' => 999999, 'quantity' => 1]], 'items.0.market_product_id'],
    'jumlah nol' => [[['market_product_id' => 1, 'quantity' => 0]], 'items.0.quantity'],
    'di bawah minimal' => [[['market_product_id' => 1, 'quantity' => 0.05]], 'items.0.quantity'],
    'lebih dari 2 angka desimal' => [[['market_product_id' => 1, 'quantity' => 1.555]], 'items.0.quantity'],
]);
