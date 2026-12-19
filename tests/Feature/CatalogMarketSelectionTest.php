<?php

use App\Models\Category;
use App\Models\Market;
use App\Models\MarketProduct;
use App\Models\Product;
use Illuminate\Support\Facades\Http;
use App\Http\Middleware\CegahRequestGanda;
use App\Models\User;

beforeEach(function () {
    config([
        'services.mapbox.token' => 'test-token',
        'market.max_route_km' => 7,
    ]);

    $this->withoutMiddleware(CegahRequestGanda::class);
    $this->actingAs(User::factory()->create(), 'sanctum');
});
/** Matrix API palsu; $jarakMeter berurutan sesuai pasar tujuan (titik asal otomatis di indeks 0). */
function fakeMatrixKatalog(array $jarakMeter): void
{
    Http::fake([
        'api.mapbox.com/directions-matrix/*' => Http::response([
            'code' => 'Ok',
            'distances' => [array_merge([0], $jarakMeter)],
            'durations' => [array_merge([0], array_map(fn ($m) => $m / 5, $jarakMeter))],
        ]),
    ]);
}

function pasarDenganProduk(Market $market, string $namaProduk, ?Category $category = null): MarketProduct
{
    $category ??= Category::firstOrCreate(['name' => 'Sayur'], ['is_active' => true]);

    $product = Product::create([
        'category_id' => $category->category_id,
        'name' => $namaProduk,
        'unit' => 'kg',
        'weight_grams' => 1000,
    ]);

    return MarketProduct::create([
        'market_id' => $market->market_id,
        'product_id' => $product->product_id,
        'price' => 10000,
        'stock' => 10,
        'is_available' => true,
    ]);
}

const TITIK_CUSTOMER = ['latitude' => -6.2050000, 'longitude' => 106.8000000];

it('satu pasar dalam jangkauan otomatis dipakai tanpa market_id', function () {
    $pasar = Market::factory()->create(['latitude' => -6.2000000, 'longitude' => 106.8000000]);
    pasarDenganProduk($pasar, 'Bayam');
    fakeMatrixKatalog([3100]);

    $this->getJson('/api/customer/catalog/products?'.http_build_query(TITIK_CUSTOMER))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('market.market_id', $pasar->market_id)
        ->assertJsonPath('market.distance_km', 3.1);
});

it('lebih dari satu pasar tanpa market_id: customer diminta memilih', function () {
    Market::factory()->create(['latitude' => -6.2000000, 'longitude' => 106.8000000]);
    Market::factory()->create(['latitude' => -6.2150000, 'longitude' => 106.8000000]);
    fakeMatrixKatalog([3100, 6500]);

    $this->getJson('/api/customer/catalog/products?'.http_build_query(TITIK_CUSTOMER))
        ->assertUnprocessable()
        ->assertJsonPath('error_code', 'MARKET_CHOICE_REQUIRED')
        ->assertJsonCount(2, 'markets');

    $this->getJson('/api/customer/catalog/categories?'.http_build_query(TITIK_CUSTOMER))
        ->assertUnprocessable()
        ->assertJsonPath('error_code', 'MARKET_CHOICE_REQUIRED');
});

it('market_id pilihan customer menentukan isi produk dan kategori', function () {
    $dekat = Market::factory()->create(['latitude' => -6.2000000, 'longitude' => 106.8000000]);
    $jauh = Market::factory()->create(['latitude' => -6.2150000, 'longitude' => 106.8000000]);

    $sayur = Category::create(['name' => 'Sayur', 'is_active' => true]);
    $bumbu = Category::create(['name' => 'Bumbu', 'is_active' => true]);
    pasarDenganProduk($dekat, 'Bayam', $sayur);
    pasarDenganProduk($jauh, 'Kunyit', $bumbu);
    fakeMatrixKatalog([3100, 6500]);

    $this->getJson('/api/customer/catalog/products?'.http_build_query(TITIK_CUSTOMER + ['market_id' => $jauh->market_id]))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.name', 'Kunyit')
        ->assertJsonPath('market.market_id', $jauh->market_id)
        ->assertJsonPath('market.distance_km', 6.5);

    $this->getJson('/api/customer/catalog/categories?'.http_build_query(TITIK_CUSTOMER + ['market_id' => $jauh->market_id]))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.name', 'Bumbu')
        ->assertJsonPath('market.market_id', $jauh->market_id);
});

it('market_id yang tidak melayani lokasi ini ditolak', function () {
    $dekat = Market::factory()->create(['latitude' => -6.2000000, 'longitude' => 106.8000000]);
    $terlalu = Market::factory()->create(['latitude' => -6.9000000, 'longitude' => 107.6000000]); // Bandung
    fakeMatrixKatalog([3100]);

    $this->getJson('/api/customer/catalog/products?'.http_build_query(TITIK_CUSTOMER + ['market_id' => $terlalu->market_id]))
        ->assertUnprocessable()
        ->assertJsonPath('error_code', 'MARKET_NOT_AVAILABLE');
});

it('pasar yang jarak tempuhnya lebih dari 7 km tidak melayani, walau dekat garis lurus', function () {
    Market::factory()->create(['latitude' => -6.2000000, 'longitude' => 106.8000000]);
    fakeMatrixKatalog([9800]);

    $this->getJson('/api/customer/catalog/products?'.http_build_query(TITIK_CUSTOMER))
        ->assertNotFound()
        ->assertJsonPath('error_code', 'OUT_OF_COVERAGE');
});

it('kategori menolak market_id tanpa koordinat', function () {
    $this->getJson('/api/customer/catalog/categories?market_id=1')->assertUnprocessable();
});