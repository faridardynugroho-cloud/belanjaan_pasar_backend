<?php

use App\Http\Middleware\CegahRequestGanda;
use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Models\UserVoucher;
use App\Models\Voucher;
use App\Services\PoinService;
use App\Models\Market;
use App\Models\MarketProduct;
use App\Models\OrderItem;
use App\Services\ReviewService;

beforeEach(function () {
    // Tes memanggil endpoint yang sama berulang, jadi pengaman request ganda dimatikan
    $this->withoutMiddleware(CegahRequestGanda::class);
});

function rewardCustomer(int $poin = 0): User
{
    return User::factory()->create(['points_balance' => $poin]);
}

function rewardVoucher(array $override = []): Voucher
{
    return Voucher::create(array_merge([
        'code' => 'ONGKIR' . fake()->unique()->numberBetween(100, 999),
        'name' => 'Gratis Ongkir',
        'applies_to' => Voucher::APPLIES_DELIVERY_FEE,
        'type' => Voucher::TYPE_FIXED,
        'value' => 10000,
        'starts_at' => now()->subDay(),
        'ends_at' => now()->addMonth(),
        'points_cost' => 50,
    ], $override));
}

function rewardProduk(): Product
{
    $kategori = Category::create(['name' => 'Sayur ' . fake()->unique()->word(), 'is_active' => true]);

    return Product::create([
        'category_id' => $kategori->category_id,
        'name' => 'Bayam',
        'unit' => 'ikat',
        'weight_grams' => 250,
    ]);
}

it('klaim harian menambah poin dan menolak klaim kedua di hari yang sama', function () {
    $user = rewardCustomer();

    $this->actingAs($user, 'sanctum')->postJson('/api/customer/points/claim')
        ->assertOk()
        ->assertJsonPath('data.total_points', 10)
        ->assertJsonPath('data.claimed_days', 1);

    $this->actingAs($user, 'sanctum')->postJson('/api/customer/points/claim')
        ->assertStatus(422)
        ->assertJsonPath('error_code', 'ALREADY_CLAIMED');

    expect($user->fresh()->points_balance)->toBe(10);
});

it('klaim bisa dilakukan kapan saja dalam sehari', function () {
    $user = rewardCustomer();

    $this->travelTo(now('Asia/Jakarta')->setTime(23, 30));

    $this->actingAs($user, 'sanctum')->postJson('/api/customer/points/claim')->assertOk();
});

it('klaim berturut-turut naik ke hari berikutnya', function () {
    $user = rewardCustomer();

    $this->actingAs($user, 'sanctum')->postJson('/api/customer/points/claim')->assertOk();

    $this->travelTo(now('Asia/Jakarta')->addDay());

    $this->actingAs($user, 'sanctum')->postJson('/api/customer/points/claim')
        ->assertOk()
        ->assertJsonPath('data.claimed_days', 2)
        ->assertJsonPath('data.total_points', 25);   // 10 + 15
});

it('bolos satu hari membuat klaim kembali ke hari ke-1', function () {
    $user = rewardCustomer();

    // klaim pertama = hari ke-1
    $this->actingAs($user, 'sanctum')->postJson('/api/customer/points/claim')->assertOk();

    // dua hari kemudian: satu hari dilewati, jadi reset
    $this->travelTo(now('Asia/Jakarta')->addDays(2));

    $this->actingAs($user, 'sanctum')->getJson('/api/customer/points')
        ->assertOk()
        ->assertJsonPath('data.today_day', 1)
        ->assertJsonPath('data.claimed_days', 0)
        ->assertJsonPath('data.days.0.status', 'siap');

    $this->actingAs($user, 'sanctum')->postJson('/api/customer/points/claim')
        ->assertOk()
        ->assertJsonPath('data.total_points', 20);   // 10 + 10, saldo lama tidak hilang
});

it('setelah hari ke-7 siklus kembali ke hari ke-1', function () {
    $user = rewardCustomer();

    // klaim 7 hari berturut-turut
    foreach (range(1, 7) as $hari) {
        $this->actingAs($user, 'sanctum')->postJson('/api/customer/points/claim')
            ->assertOk()
            ->assertJsonPath('data.today_day', $hari);

        $this->travelTo(now('Asia/Jakarta')->addDay());
    }

    // hari ke-8 = hari ke-1 siklus baru
    $this->actingAs($user, 'sanctum')->postJson('/api/customer/points/claim')
        ->assertOk()
        ->assertJsonPath('data.today_day', 1)
        ->assertJsonPath('data.claimed_days', 1)
        ->assertJsonPath('data.total_points', 250);   // 240 dari siklus pertama + 10
});

it('memberi 30 poin untuk setiap produk yang diulas, sekali per produk', function () {
    $user = rewardCustomer();
    $pasar = Market::factory()->create();
    $pesanan = Order::factory()->create([
        'user_id' => $user->user_id,
        'market_id' => $pasar->market_id,
        'status' => Order::STATUS_COMPLETED,
    ]);

    $buatItem = function () use ($pasar, $pesanan): OrderItem {
        $produk = rewardProduk();
        $mp = MarketProduct::create([
            'market_id' => $pasar->market_id,
            'product_id' => $produk->product_id,
            'price' => 5000,
            'stock' => 10,
        ]);

        return OrderItem::create([
            'order_id' => $pesanan->order_id,
            'market_product_id' => $mp->market_product_id,
            'product_name' => $produk->name,
            'unit' => 'ikat',
            'quantity' => 1,
            'unit_price' => 5000,
            'subtotal' => 5000,
        ]);
    };

    $itemA = $buatItem();
    $itemB = $buatItem();

    ReviewService::nilaiProduk($user, $itemA, 5, 'Segar');
    expect($user->fresh()->points_balance)->toBe(30);

    // produk kedua di pesanan yang sama dapat hadiahnya sendiri
    ReviewService::nilaiProduk($user, $itemB, 4);
    expect($user->fresh()->points_balance)->toBe(60);

    // mengulas produk yang sama lagi ditolak dan tidak menambah poin
    expect(fn() => ReviewService::nilaiProduk($user, $itemA, 5))->toThrow(DomainException::class);
    expect($user->fresh()->points_balance)->toBe(60);

    expect(\App\Models\PointTransaction::where('type', 'review_reward')->count())->toBe(2);
});

it('menukar voucher memotong poin dan mencatat riwayat', function () {
    $user = rewardCustomer(100);
    $voucher = rewardVoucher();

    $this->actingAs($user, 'sanctum')->postJson("/api/customer/vouchers/{$voucher->voucher_id}/redeem")
        ->assertCreated()
        ->assertJsonPath('total_points', 50)
        ->assertJsonPath('data.status', 'aktif');

    expect($user->fresh()->points_balance)->toBe(50);
    $this->assertDatabaseHas('point_transactions', [
        'user_id' => $user->user_id,
        'type' => 'voucher_redeem',
        'amount' => -50,
        'balance_after' => 50,
    ]);
});

it('menolak penukaran bila poin kurang tanpa mengubah apa pun', function () {
    $user = rewardCustomer(30);
    $voucher = rewardVoucher();

    $this->actingAs($user, 'sanctum')->postJson("/api/customer/vouchers/{$voucher->voucher_id}/redeem")
        ->assertStatus(422)
        ->assertJsonPath('error_code', 'POINTS_INSUFFICIENT');

    expect($user->fresh()->points_balance)->toBe(30);
    expect(UserVoucher::count())->toBe(0);
});

it('menolak penukaran bila kuota habis', function () {
    $voucher = rewardVoucher(['quota' => 1]);

    $a = rewardCustomer(100);
    $b = rewardCustomer(100);

    $this->actingAs($a, 'sanctum')->postJson("/api/customer/vouchers/{$voucher->voucher_id}/redeem")->assertCreated();
    $this->actingAs($b, 'sanctum')->postJson("/api/customer/vouchers/{$voucher->voucher_id}/redeem")
        ->assertStatus(422)
        ->assertJsonPath('error_code', 'VOUCHER_SOLD_OUT');

    expect($b->fresh()->points_balance)->toBe(100);
});

it('favorit bersifat idempotent dan bisa dihapus', function () {
    $user = rewardCustomer();
    $produk = rewardProduk();

    $this->actingAs($user, 'sanctum')->putJson("/api/customer/favorites/{$produk->product_id}")->assertOk();
    $this->actingAs($user, 'sanctum')->putJson("/api/customer/favorites/{$produk->product_id}")->assertOk();

    expect($user->favorites()->count())->toBe(1);

    $this->actingAs($user, 'sanctum')->getJson('/api/customer/favorites')
        ->assertOk()
        ->assertJsonPath('data.0', $produk->product_id);

    $this->actingAs($user, 'sanctum')->deleteJson("/api/customer/favorites/{$produk->product_id}")->assertOk();
    expect($user->favorites()->count())->toBe(0);
});

it('menolak penukaran kedua bila batas per customer 1', function () {
    $user = rewardCustomer(200);
    $voucher = rewardVoucher(['per_user_limit' => 1]);

    $this->actingAs($user, 'sanctum')->postJson("/api/customer/vouchers/{$voucher->voucher_id}/redeem")
        ->assertCreated();

    $this->actingAs($user, 'sanctum')->postJson("/api/customer/vouchers/{$voucher->voucher_id}/redeem")
        ->assertStatus(422)
        ->assertJsonPath('error_code', 'VOUCHER_LIMIT_REACHED');

    // poin tidak terpotong dua kali dan hanya ada satu voucher
    expect($user->fresh()->points_balance)->toBe(150);
    expect(UserVoucher::where('user_id', $user->user_id)->count())->toBe(1);
});

it('mengizinkan penukaran berulang sampai batas per customer', function () {
    $user = rewardCustomer(300);
    $voucher = rewardVoucher(['per_user_limit' => 2]);

    $this->actingAs($user, 'sanctum')->postJson("/api/customer/vouchers/{$voucher->voucher_id}/redeem")->assertCreated();
    $this->actingAs($user, 'sanctum')->postJson("/api/customer/vouchers/{$voucher->voucher_id}/redeem")->assertCreated();

    $this->actingAs($user, 'sanctum')->postJson("/api/customer/vouchers/{$voucher->voucher_id}/redeem")
        ->assertStatus(422)
        ->assertJsonPath('error_code', 'VOUCHER_LIMIT_REACHED');

    expect($user->fresh()->points_balance)->toBe(200);
});

it('katalog menandai voucher yang sudah mencapai batas penukaran', function () {
    $user = rewardCustomer(100);
    $voucher = rewardVoucher(['per_user_limit' => 1]);

    $this->actingAs($user, 'sanctum')->getJson('/api/customer/vouchers')
        ->assertOk()
        ->assertJsonPath('data.0.limit_reached', false);

    $this->actingAs($user, 'sanctum')->postJson("/api/customer/vouchers/{$voucher->voucher_id}/redeem")
        ->assertCreated();

    $this->actingAs($user, 'sanctum')->getJson('/api/customer/vouchers')
        ->assertJsonPath('data.0.limit_reached', true);
});

it('voucher yang dihidupkan lagi membuat jatah per customer mulai dari nol (tukar poin)', function () {
    $user = rewardCustomer(300);
    $voucher = rewardVoucher(['per_user_limit' => 1]);

    $this->actingAs($user, 'sanctum')->postJson("/api/customer/vouchers/{$voucher->voucher_id}/redeem")->assertCreated();

    // Masih nonaktif lalu dihidupkan lagi: periode baru
    $this->travel(1)->minutes();
    $voucher->update(['is_active' => false]);
    $this->travel(1)->minutes();
    $voucher->update(['is_active' => true]);
    $this->travel(1)->minutes();

    $this->actingAs($user, 'sanctum')->getJson('/api/customer/vouchers')
        ->assertJsonPath('data.0.limit_reached', false);

    $this->actingAs($user, 'sanctum')->postJson("/api/customer/vouchers/{$voucher->voucher_id}/redeem")->assertCreated();

    // Batas tetap berlaku di dalam periode baru
    $this->actingAs($user, 'sanctum')->postJson("/api/customer/vouchers/{$voucher->voucher_id}/redeem")
        ->assertStatus(422)
        ->assertJsonPath('error_code', 'VOUCHER_LIMIT_REACHED');
});

it('mengubah voucher tanpa menghidupkannya lagi tidak mereset jatah per customer', function () {
    $user = rewardCustomer(300);
    $voucher = rewardVoucher(['per_user_limit' => 1]);

    $this->actingAs($user, 'sanctum')->postJson("/api/customer/vouchers/{$voucher->voucher_id}/redeem")->assertCreated();

    $this->travel(1)->minutes();
    $voucher->update(['name' => 'Gratis Ongkir Baru']);

    expect($voucher->fresh()->period_started_at)->toBeNull();

    $this->actingAs($user, 'sanctum')->postJson("/api/customer/vouchers/{$voucher->voucher_id}/redeem")
        ->assertStatus(422)
        ->assertJsonPath('error_code', 'VOUCHER_LIMIT_REACHED');
});
