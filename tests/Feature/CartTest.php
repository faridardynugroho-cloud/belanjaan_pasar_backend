<?php

use App\Http\Middleware\CegahRequestGanda;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Category;
use App\Models\Market;
use App\Models\MarketProduct;
use App\Models\Product;
use App\Models\User;

beforeEach(function () {
    // Tes menambah produk yang sama berturut-turut, jadi anti klik ganda dimatikan
    $this->withoutMiddleware(CegahRequestGanda::class);
});

function cartLogin(): User
{
    $user = User::factory()->create();
    test()->actingAs($user, 'sanctum');

    return $user;
}

function cartProduk(Market $market, float $stok = 10): MarketProduct
{
    $category = Category::create(['name' => 'Kategori ' . fake()->unique()->word(), 'is_active' => true]);
    $product = Product::create([
        'category_id' => $category->category_id,
        'name' => 'Produk ' . fake()->unique()->word(),
        'unit' => 'kg',
        'weight_grams' => 1000,
    ]);

    return MarketProduct::create([
        'market_id' => $market->market_id,
        'product_id' => $product->product_id,
        'price' => 10000,
        'stock' => $stok,
        'is_available' => true,
    ]);
}

function cartTambah(MarketProduct $mp, float $jumlah, ?string $catatan = null)
{
    return test()->postJson('/api/customer/cart/items', [
        'market_product_id' => $mp->market_product_id,
        'quantity' => $jumlah,
        'note' => $catatan,
    ]);
}

function cartLihat(Market $market)
{
    return test()->getJson('/api/customer/cart?market_id=' . $market->market_id);
}

it('menolak tamu', function () {
    $this->getJson('/api/customer/cart?market_id=1')->assertUnauthorized();
});

it('menyimpan keranjang terpisah untuk tiap pasar', function () {
    cartLogin();
    [$a, $b] = [Market::factory()->create(), Market::factory()->create()];
    $cabai = cartProduk($a);
    $telur = cartProduk($b);

    cartTambah($cabai, 1)->assertCreated();
    cartTambah($telur, 2)->assertCreated();

    expect(Cart::count())->toBe(2);

    cartLihat($a)
        ->assertOk()
        ->assertJsonCount(1, 'data.items')
        ->assertJsonPath('data.items.0.market_product_id', $cabai->market_product_id)
        ->assertJsonPath('data.other_carts.0.market_id', $b->market_id)
        ->assertJsonPath('data.other_carts.0.item_count', 1);

    cartLihat($b)->assertJsonPath('data.items.0.market_product_id', $telur->market_product_id);
});

it('menggabungkan produk yang sama dan mempertahankan catatan lama', function () {
    cartLogin();
    $ayam = cartProduk(Market::factory()->create());

    cartTambah($ayam, 1, 'potong 4')->assertCreated();
    cartTambah($ayam, 1.5)->assertOk()
        ->assertJsonPath('data.quantity', 2.5)
        ->assertJsonPath('data.note', 'potong 4');
    cartTambah($ayam, 1, 'potong 8')->assertJsonPath('data.note', 'potong 8');

    expect(CartItem::count())->toBe(1);
});

it('menolak jumlah yang melebihi stok, termasuk yang sudah di keranjang', function () {
    cartLogin();
    $ayam = cartProduk(Market::factory()->create(), stok: 3);

    cartTambah($ayam, 2)->assertCreated();
    cartTambah($ayam, 2)->assertUnprocessable()->assertJsonPath('error_code', 'STOCK_NOT_ENOUGH');

    expect((float) CartItem::first()->quantity)->toBe(2.0);
});

it('mengubah jumlah, mengosongkan catatan, dan menghapus item', function () {
    cartLogin();
    $ayam = cartProduk(Market::factory()->create(), stok: 5);
    $id = cartTambah($ayam, 2, 'potong 4')->json('data.cart_item_id');

    $this->patchJson("/api/customer/cart/items/$id", ['quantity' => 6])->assertUnprocessable();
    $this->patchJson("/api/customer/cart/items/$id", ['quantity' => 4.5, 'note' => ''])
        ->assertOk()
        ->assertJsonPath('data.quantity', 4.5)
        ->assertJsonPath('data.note', null);

    $this->deleteJson("/api/customer/cart/items/$id")->assertOk();
    expect(CartItem::count())->toBe(0);
});

it('tidak bisa menyentuh keranjang customer lain', function () {
    cartLogin();
    $market = Market::factory()->create();
    $id = cartTambah(cartProduk($market), 1)->json('data.cart_item_id');

    cartLogin();

    $this->patchJson("/api/customer/cart/items/$id", ['quantity' => 2])->assertNotFound();
    $this->deleteJson("/api/customer/cart/items/$id")->assertNotFound();
    cartLihat($market)->assertJsonCount(0, 'data.items');
});