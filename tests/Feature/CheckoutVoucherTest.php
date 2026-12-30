<?php

use App\Models\Category;
use App\Models\Market;
use App\Models\MarketProduct;
use App\Models\Product;
use App\Models\User;
use App\Models\UserVoucher;
use App\Models\Voucher;

function voucherLogin(): User
{
    $user = User::factory()->create();
    test()->actingAs($user, 'sanctum');

    return $user;
}
function voucherMilik(User $user, array $override = [], array $klaim = []): UserVoucher
{
    $voucher = Voucher::create(array_merge([
        'code' => 'V' . fake()->unique()->numberBetween(1000, 9999),
        'name' => 'Voucher ' . fake()->unique()->word(),
        'applies_to' => Voucher::APPLIES_SUBTOTAL,
        'type' => Voucher::TYPE_FIXED,
        'value' => 5000,
        'starts_at' => now()->subDay(),
        'ends_at' => now()->addMonth(),
        'points_cost' => 10,
    ], $override));

    return UserVoucher::create(array_merge([
        'user_id' => $user->getKey(),
        'voucher_id' => $voucher->getKey(),
        'points_spent' => 10,
        'redeemed_at' => now(),
    ], $klaim));
}

/** Satu produk seharga Rp20.000 */
function voucherCek(float $jumlah = 5, float $ongkir = 10000)
{
    $category = Category::create(['name' => 'Kategori ' . fake()->unique()->word(), 'is_active' => true]);
    $product = Product::create([
        'category_id' => $category->category_id,
        'name' => 'Produk ' . fake()->unique()->word(),
        'unit' => 'kg',
        'weight_grams' => 1000,
    ]);
    $mp = MarketProduct::create([
        'market_id' => Market::factory()->create()->market_id,
        'product_id' => $product->product_id,
        'price' => 20000,
        'stock' => 100,
        'is_available' => true,
    ]);

    return test()->postJson('/api/customer/checkout/voucher', [
        'items' => [['market_product_id' => $mp->market_product_id, 'quantity' => $jumlah]],
        'delivery_fee' => $ongkir,
    ]);
}
it('memilih satu voucher belanja dan satu ongkir dengan potongan terbesar', function () {
    $user = voucherLogin();
    voucherMilik($user, ['value' => 5000]);
    $belanja = voucherMilik($user, ['type' => Voucher::TYPE_PERCENT, 'value' => 10]); // 10.000
    voucherMilik($user, ['applies_to' => Voucher::APPLIES_DELIVERY_FEE, 'value' => 4000]);
    $ongkir = voucherMilik($user, ['applies_to' => Voucher::APPLIES_DELIVERY_FEE, 'value' => 8000]);

    voucherCek()
        ->assertOk()
        ->assertJsonPath('data.subtotal.user_voucher_id', $belanja->user_voucher_id)
        ->assertJsonPath('data.subtotal.discount', 10000)
        ->assertJsonPath('data.delivery_fee.user_voucher_id', $ongkir->user_voucher_id)
        ->assertJsonPath('data.delivery_fee.discount', 8000);
});

it('melewati voucher yang minimal belanjanya belum tercapai', function () {
    $user = voucherLogin();
    voucherMilik($user, ['value' => 50000, 'min_purchase' => 200000]);
    $kecil = voucherMilik($user, ['value' => 3000]);

    voucherCek()->assertJsonPath('data.subtotal.user_voucher_id', $kecil->user_voucher_id);
});

it('membatasi potongan ongkir sebesar ongkirnya', function () {
    $user = voucherLogin();
    voucherMilik($user, ['applies_to' => Voucher::APPLIES_DELIVERY_FEE, 'value' => 50000]);

    voucherCek(ongkir: 7000)->assertJsonPath('data.delivery_fee.discount', 7000);
    voucherCek(ongkir: 0)->assertJsonPath('data.delivery_fee', null);
});

it('tidak memakai voucher terpakai, kedaluwarsa, atau milik orang lain', function () {
    $user = voucherLogin();
    voucherMilik($user, klaim: ['used_at' => now()]);
    voucherMilik($user, klaim: ['expires_at' => now()->subMinute()]);
    voucherMilik(User::factory()->create());

    voucherCek()->assertOk()->assertJsonPath('data.subtotal', null);
});

it('mengirim semua voucher aktif beserta alasan kalau belum memenuhi syarat', function () {
    $user = User::factory()->create();
    test()->actingAs($user, 'sanctum');
    voucherMilik($user, ['value' => 3000]);
    voucherMilik($user, ['min_purchase' => 500000]);

    $opsi = voucherCek()->assertOk()->assertJsonCount(2, 'data.options')->json('data.options');

    expect(collect($opsi)->where('discount', '>', 0))->toHaveCount(1);
    expect(collect($opsi)->whereNotNull('reason'))->toHaveCount(1);
});