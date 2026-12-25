<?php

use App\Models\Category;
use App\Models\Market;
use App\Models\MarketProduct;
use App\Models\Product;
use App\Models\ProductDiscount;
use App\Http\Middleware\CegahRequestGanda;
use App\Models\User;

beforeEach(function () {
    // Tanpa token Mapbox, MarketLocator jatuh ke garis lurus. Tes tidak memanggil jaringan.
    config(['services.mapbox.token' => null]);

    // Katalog sekarang khusus customer yang login; request berulang di satu tes tidak boleh kena pengaman ganda.
    $this->withoutMiddleware(CegahRequestGanda::class);
    $this->actingAs(User::factory()->create(), 'sanctum');
});

function catalogBuatPasar(float $lat, float $lng, array $override = []): Market
{
    return Market::create(array_merge([
        'name' => 'Pasar ' . fake()->unique()->word(),
        'address' => 'Jl. Pasar Test',
        'latitude' => $lat,
        'longitude' => $lng,
        'is_active' => true,
    ], $override));
}

function catalogBuatProduk(Market $market, array $produk = [], array $pasarProduk = [], ?Category $category = null): MarketProduct
{
    $category ??= Category::create(['name' => 'Kategori ' . fake()->unique()->word(), 'is_active' => true]);

    $product = Product::create(array_merge([
        'category_id' => $category->category_id,
        'name' => 'Produk ' . fake()->unique()->word(),
        'unit' => 'kg',
        'weight_grams' => 1000,
    ], $produk));

    return MarketProduct::create(array_merge([
        'market_id' => $market->market_id,
        'product_id' => $product->product_id,
        'price' => 10000,
        'stock' => 10,
        'is_available' => true,
    ], $pasarProduk));
}

function catalogQuery(array $extra = []): string
{
    return '/api/customer/catalog/products?' . http_build_query(array_merge([
        'latitude' => -6.21,
        'longitude' => 106.81,
    ], $extra));
}

it('memilih pasar terdekat dan hanya menampilkan produk pasar itu', function () {
    $dekat = catalogBuatPasar(-6.20, 106.80);
    $jauh = catalogBuatPasar(-6.90, 107.60); // Bandung

    catalogBuatProduk($dekat, ['name' => 'Beras Dekat']);
    catalogBuatProduk($jauh, ['name' => 'Beras Jauh']);

    $this->getJson(catalogQuery())
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.name', 'Beras Dekat')
        ->assertJsonPath('market.market_id', $dekat->market_id)
        ->assertJsonPath('data.0.market.name', $dekat->name);
});

it('menampilkan harga akhir, harga coret, hemat, dan persen kalau ada diskon berlaku', function () {
    $pasar = catalogBuatPasar(-6.20, 106.80);
    $mp = catalogBuatProduk($pasar, [], ['price' => 10000]);

    ProductDiscount::create([
        'market_product_id' => $mp->market_product_id,
        'type' => 'percent',
        'value' => 20,
        'starts_at' => now()->subDay(),
        'ends_at' => now()->addDay(),
        'is_active' => true,
    ]);

    $json = $this->getJson(catalogQuery())->assertOk()->json('data.0');

    expect($json['final_price'])->toEqual(8000)
        ->and($json['original_price'])->toEqual(10000)
        ->and($json['discount_amount'])->toEqual(2000)
        ->and($json['discount_percent'])->toBe(20);
});

it('tidak memakai diskon yang sudah kedaluwarsa atau nonaktif', function () {
    $pasar = catalogBuatPasar(-6.20, 106.80);
    $mp = catalogBuatProduk($pasar, [], ['price' => 10000]);

    ProductDiscount::create([
        'market_product_id' => $mp->market_product_id,
        'type' => 'fixed',
        'value' => 3000,
        'starts_at' => now()->subDays(3),
        'ends_at' => now()->subDay(),
        'is_active' => true,
    ]);

    $json = $this->getJson(catalogQuery())->assertOk()->json('data.0');

    expect($json['final_price'])->toEqual(10000)
        ->and($json['original_price'])->toBeNull()
        ->and($json['discount_percent'])->toBeNull();
});

it('menampilkan stok habis di bawah, menyembunyikan tidak tersedia dan kategori nonaktif', function () {
    $pasar = catalogBuatPasar(-6.20, 106.80);
    $nonaktif = Category::create(['name' => 'Nonaktif', 'is_active' => false]);

    catalogBuatProduk($pasar, ['name' => 'Tampil']);
    catalogBuatProduk($pasar, ['name' => 'Stok Habis'], ['stock' => 0]);
    catalogBuatProduk($pasar, ['name' => 'Tidak Tersedia'], ['is_available' => false]);
    catalogBuatProduk($pasar, ['name' => 'Kategori Mati'], [], $nonaktif);

    $this->getJson(catalogQuery())
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.name', 'Tampil')
        ->assertJsonPath('data.1.name', 'Stok Habis');
});

it('mengabaikan pasar nonaktif', function () {
    $mati = catalogBuatPasar(-6.20, 106.80, ['is_active' => false]);
    $hidup = catalogBuatPasar(-6.22, 106.82);

    catalogBuatProduk($mati, ['name' => 'Di Pasar Mati']);
    catalogBuatProduk($hidup, ['name' => 'Di Pasar Hidup']);

    $this->getJson(catalogQuery())
        ->assertOk()
        ->assertJsonPath('market.market_id', $hidup->market_id)
        ->assertJsonPath('data.0.name', 'Di Pasar Hidup');
});

it('bisa filter per kategori dan cari berdasarkan nama', function () {
    $pasar = catalogBuatPasar(-6.20, 106.80);
    $sayur = Category::create(['name' => 'Sayur', 'is_active' => true]);
    $daging = Category::create(['name' => 'Daging', 'is_active' => true]);

    catalogBuatProduk($pasar, ['name' => 'Bayam'], [], $sayur);
    catalogBuatProduk($pasar, ['name' => 'Kangkung'], [], $sayur);
    catalogBuatProduk($pasar, ['name' => 'Daging Sapi'], [], $daging);

    $this->getJson(catalogQuery(['category_id' => $sayur->category_id]))
        ->assertOk()
        ->assertJsonCount(2, 'data');

    $this->getJson(catalogQuery(['search' => 'sapi']))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.name', 'Daging Sapi');
});

it('link paginasi membawa koordinat dan filter', function () {
    $pasar = catalogBuatPasar(-6.20, 106.80);

    foreach (range(1, 3) as $i) {
        catalogBuatProduk($pasar);
    }

    $next = $this->getJson(catalogQuery(['per_page' => 2]))
        ->assertOk()
        ->json('links.next');

    expect($next)->toContain('latitude=-6.21')
        ->and($next)->toContain('longitude=106.81')
        ->and($next)->toContain('per_page=2');

    $this->getJson($next)->assertOk()->assertJsonCount(1, 'data');
});

it('memberi 422 kalau koordinat tidak dikirim', function () {
    $this->getJson('/api/customer/catalog/products')
        ->assertStatus(422)
        ->assertJsonValidationErrors(['latitude', 'longitude']);
});

it('memberi 404 kalau tidak ada pasar aktif', function () {
    $this->getJson(catalogQuery())->assertNotFound();
});

it('menampilkan detail produk dan 404 untuk produk yang tidak tersedia', function () {
    $pasar = catalogBuatPasar(-6.20, 106.80);
    $ada = catalogBuatProduk($pasar, ['name' => 'Telur', 'description' => 'Telur ayam negeri']);
    $mati = catalogBuatProduk($pasar, [], ['is_available' => false]);

    $this->getJson("/api/customer/catalog/products/{$ada->market_product_id}")
        ->assertOk()
        ->assertJsonPath('data.name', 'Telur')
        ->assertJsonPath('data.description', 'Telur ayam negeri');

    $this->getJson("/api/customer/catalog/products/{$mati->market_product_id}")->assertNotFound();
});

it('hanya menampilkan kategori aktif', function () {
    Category::create(['name' => 'Sayur', 'is_active' => true]);
    Category::create(['name' => 'Arsip', 'is_active' => false]);

    $this->getJson('/api/customer/catalog/categories')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.name', 'Sayur');
});

it('kategori per lokasi hanya yang punya produk tersedia di pasar terdekat', function () {
    $dekat = catalogBuatPasar(-6.21, 106.81);
    $jauh = catalogBuatPasar(-6.60, 107.20);

    $bumbu = Category::create(['name' => 'Bumbu', 'is_active' => true]);
    $sayur = Category::create(['name' => 'Sayur', 'is_active' => true]);

    catalogBuatProduk($dekat, [], [], $bumbu);
    catalogBuatProduk($dekat, [], [], $bumbu);
    catalogBuatProduk($dekat, [], ['stock' => 0], $sayur); // stok habis
    catalogBuatProduk($jauh, [], [], $sayur);              // pasar lain

    $this->getJson('/api/customer/catalog/categories?' . http_build_query(['latitude' => -6.21, 'longitude' => 106.81]))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.name', 'Bumbu')
        ->assertJsonPath('data.0.products_count', 2)
        ->assertJsonPath('market.market_id', $dekat->market_id);
});

it('kategori per lokasi menolak koordinat yang tidak lengkap', function () {
    $this->getJson('/api/customer/catalog/categories?latitude=-6.21')->assertUnprocessable();
});
