<?php

use App\Models\Category;
use App\Models\Market;
use App\Models\MarketProduct;
use App\Models\Product;
use App\Models\User;

it('menampilkan semua favorit dengan harga dan stok pasar yang diminta', function () {
    $user = User::factory()->create();
    $this->actingAs($user, 'sanctum');

    $pasar = fn (string $nama) => Market::create([
        'name' => $nama, 'address' => 'Jl. Tes', 'latitude' => -6.2, 'longitude' => 106.8, 'is_active' => true,
    ]);
    $a = $pasar('Pasar A');
    $b = $pasar('Pasar B');

    $kategori = Category::create(['name' => 'Sayur', 'is_active' => true]);
    $produk = fn (string $nama) => Product::create([
        'category_id' => $kategori->category_id, 'name' => $nama, 'unit' => 'kg', 'weight_grams' => 1000,
    ]);
    $cabai = $produk('Cabai');
    $telur = $produk('Telur');

    foreach ([[$a, $cabai, 40000], [$b, $cabai, 45000], [$a, $telur, 30000]] as [$m, $p, $harga]) {
        MarketProduct::create([
            'market_id' => $m->market_id, 'product_id' => $p->product_id,
            'price' => $harga, 'stock' => 10, 'is_available' => true,
        ]);
    }

    $user->favoriteProducts()->attach($cabai->product_id);
    $user->favoriteProducts()->attach($telur->product_id);

    $this->getJson('/api/customer/favorites/products?market_id=' . $b->market_id)
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.name', 'Telur')
        ->assertJsonPath('data.0.is_available', false)
        ->assertJsonPath('data.0.final_price', null)
        ->assertJsonPath('data.1.name', 'Cabai')
        ->assertJsonPath('data.1.final_price', 45000);
});