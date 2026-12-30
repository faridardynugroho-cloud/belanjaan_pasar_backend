<?php

use App\Enums\UserRole;
use App\Models\Address;
use App\Models\Market;
use App\Models\User;

beforeEach(function () {
    // Tanpa token Mapbox, MarketLocator jatuh ke garis lurus. Tes tidak memanggil jaringan.
    config(['services.mapbox.token' => null]);
});

function alamatBuatPasar(float $lat = -6.20, float $lng = 106.80): Market
{
    return Market::create([
        'name' => 'Pasar ' . fake()->unique()->word(),
        'address' => 'Jl. Pasar Test',
        'latitude' => $lat,
        'longitude' => $lng,
        'is_active' => true,
    ]);
}

function alamatPayload(array $override = []): array
{
    return array_merge([
        'label' => 'Rumah',
        'recipient_name' => 'Siti Aminah',
        'recipient_phone' => '081299990001',
        'street_address' => 'Jl. Melati No. 14 RT 04/RW 02',
        'kelurahan' => 'Petukangan Utara',
        'kecamatan' => 'Pesanggrahan',
        'city' => 'Jakarta Selatan',
        'postal_code' => '12260',
        'landmark' => 'Pagar hijau dekat masjid',
        'latitude' => -6.21,
        'longitude' => 106.81,
    ], $override);
}

function alamatCustomer(array $override = []): User
{
    return User::factory()->create(array_merge(['phone' => '081234500001'], $override));
}

it('menolak akses tanpa login dan akun non-customer', function () {
    $this->getJson('/api/customer/addresses')->assertUnauthorized();

    $driver = User::factory()->create(['role' => UserRole::Driver->value]);
    $this->actingAs($driver, 'sanctum')->getJson('/api/customer/addresses')->assertForbidden();
});

it('membuat alamat pertama sebagai utama, menyusun full_address, dan mengisi pasar serta jarak', function () {
    $pasar = alamatBuatPasar();
    $customer = alamatCustomer();

    $this->actingAs($customer, 'sanctum')
        ->postJson('/api/customer/addresses', alamatPayload())
        ->assertCreated()
        ->assertJsonPath('data.full_address', 'Jl. Melati No. 14 RT 04/RW 02, Petukangan Utara, Pesanggrahan, Jakarta Selatan 12260 (Pagar hijau dekat masjid)')
        ->assertJsonPath('data.street_address', 'Jl. Melati No. 14 RT 04/RW 02')
        ->assertJsonPath('data.kelurahan', 'Petukangan Utara')
        ->assertJsonPath('data.kecamatan', 'Pesanggrahan')
        ->assertJsonPath('data.is_default', true)
        ->assertJsonPath('data.market_id', $pasar->market_id)
        ->assertJsonPath('data.recipient_phone', '081299990001');

    expect(Address::count())->toBe(1)
        ->and(Address::first()->distance_km)->not->toBeNull();
});

it('menjadikan alamat baru utama bila diminta dan menurunkan yang lama', function () {
    alamatBuatPasar();
    $customer = alamatCustomer();
    $this->actingAs($customer, 'sanctum');

    $pertama = $this->postJson('/api/customer/addresses', alamatPayload())->json('data.address_id');
    $kedua = $this->postJson('/api/customer/addresses', alamatPayload(['label' => 'Kantor', 'is_default' => true]))
        ->assertCreated()
        ->json('data.address_id');

    expect(Address::find($pertama)->is_default)->toBeFalse()
        ->and(Address::find($kedua)->is_default)->toBeTrue();
});

it('menambah alamat tanpa mengubah alamat utama bila tidak diminta', function () {
    alamatBuatPasar();
    $customer = alamatCustomer();
    $this->actingAs($customer, 'sanctum');

    $pertama = $this->postJson('/api/customer/addresses', alamatPayload())->json('data.address_id');
    $this->postJson('/api/customer/addresses', alamatPayload(['label' => 'Kantor']))->assertCreated()
        ->assertJsonPath('data.is_default', false);

    expect(Address::find($pertama)->is_default)->toBeTrue();
});

it('menolak titik di luar jangkauan dan tidak menyimpan apa pun', function () {
    alamatBuatPasar(-6.20, 106.80);

    $this->actingAs(alamatCustomer(), 'sanctum')
        ->postJson('/api/customer/addresses', alamatPayload(['latitude' => -6.90, 'longitude' => 107.60]))
        ->assertNotFound()
        ->assertJsonPath('error_code', 'OUT_OF_COVERAGE');

    expect(Address::count())->toBe(0);
});

it('meminta customer memilih pasar bila ada lebih dari satu', function () {
    $a = alamatBuatPasar(-6.20, 106.80);
    alamatBuatPasar(-6.21, 106.82);
    $this->actingAs(alamatCustomer(), 'sanctum');

    $this->postJson('/api/customer/addresses', alamatPayload())
        ->assertStatus(422)
        ->assertJsonPath('error_code', 'MARKET_CHOICE_REQUIRED');

    $this->postJson('/api/customer/addresses', alamatPayload(['market_id' => $a->market_id]))
        ->assertCreated()
        ->assertJsonPath('data.market_id', $a->market_id);
});

it('memvalidasi kolom wajib', function () {
    alamatBuatPasar();
    $payload = alamatPayload();
    unset($payload['kelurahan']);

    $this->actingAs(alamatCustomer(), 'sanctum')
        ->postJson('/api/customer/addresses', $payload)
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['kelurahan']);
});

it('hanya menampilkan alamat milik sendiri', function () {
    alamatBuatPasar();
    $saya = alamatCustomer();
    $orang = alamatCustomer(['phone' => '081234500002']);

    $this->actingAs($orang, 'sanctum')->postJson('/api/customer/addresses', alamatPayload(['label' => 'Milik orang']));
    $punyaSaya = $this->actingAs($saya, 'sanctum')->postJson('/api/customer/addresses', alamatPayload())->json('data.address_id');
    $punyaOrang = Address::where('label', 'Milik orang')->value('address_id');

    $this->getJson('/api/customer/addresses')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.address_id', $punyaSaya);

    $this->getJson("/api/customer/addresses/{$punyaOrang}")->assertNotFound()->assertJsonPath('error_code', 'ADDRESS_NOT_FOUND');
    $this->putJson("/api/customer/addresses/{$punyaOrang}", alamatPayload())->assertNotFound();
    $this->deleteJson("/api/customer/addresses/{$punyaOrang}")->assertNotFound();
});

it('mengubah alamat: full_address disusun ulang dan pasar tetap bila titik tidak berubah', function () {
    $pasar = alamatBuatPasar();
    $this->actingAs(alamatCustomer(), 'sanctum');

    $id = $this->postJson('/api/customer/addresses', alamatPayload())->json('data.address_id');

    $this->putJson("/api/customer/addresses/{$id}", alamatPayload(['street_address' => 'Jl. Mawar No. 3', 'kelurahan' => 'Bintaro']))
        ->assertOk()
        ->assertJsonPath('data.full_address', 'Jl. Mawar No. 3, Bintaro, Pesanggrahan, Jakarta Selatan 12260 (Pagar hijau dekat masjid)')
        ->assertJsonPath('data.market_id', $pasar->market_id);
});

it('menghitung ulang pasar saat titik dipindah ke luar jangkauan dan menolaknya', function () {
    alamatBuatPasar();
    $this->actingAs(alamatCustomer(), 'sanctum');

    $id = $this->postJson('/api/customer/addresses', alamatPayload())->json('data.address_id');

    $this->putJson("/api/customer/addresses/{$id}", alamatPayload(['latitude' => -6.90, 'longitude' => 107.60]))
        ->assertNotFound()
        ->assertJsonPath('error_code', 'OUT_OF_COVERAGE');

    expect((float) Address::find($id)->latitude)->toBe(-6.21);
});

it('mengganti alamat utama lewat endpoint default', function () {
    alamatBuatPasar();
    $this->actingAs(alamatCustomer(), 'sanctum');

    $pertama = $this->postJson('/api/customer/addresses', alamatPayload())->json('data.address_id');
    $kedua = $this->postJson('/api/customer/addresses', alamatPayload(['label' => 'Kantor']))->json('data.address_id');

    $this->patchJson("/api/customer/addresses/{$kedua}/default")->assertOk()->assertJsonPath('data.is_default', true);

    expect(Address::find($pertama)->is_default)->toBeFalse()
        ->and(Address::find($kedua)->is_default)->toBeTrue();
});

it('menghapus alamat utama dan menggantinya dengan alamat tertua yang tersisa', function () {
    alamatBuatPasar();
    $this->actingAs(alamatCustomer(), 'sanctum');

    $pertama = $this->postJson('/api/customer/addresses', alamatPayload())->json('data.address_id');
    $kedua = $this->postJson('/api/customer/addresses', alamatPayload(['label' => 'Kantor', 'is_default' => true]))->json('data.address_id');

    $this->deleteJson("/api/customer/addresses/{$kedua}")->assertOk();

    expect(Address::find($kedua))->toBeNull()
        ->and(Address::find($pertama)->is_default)->toBeTrue();
});

it('menyusun full_address tanpa bagian yang kosong', function () {
    expect(Address::buildFullAddress('Jl. Melati 14', null, 'Pesanggrahan', null, null))
        ->toBe('Jl. Melati 14, Pesanggrahan')
        ->and(Address::buildFullAddress(null, null, null, null, null))->toBe('');
});

it('menaruh patokan di akhir full_address dalam kurung', function () {
    expect(Address::buildFullAddress('Jl. Melati 14', null, 'Pesanggrahan', null, null, "Pagar hitam\ndekat meteran"))
        ->toBe('Jl. Melati 14, Pesanggrahan (Pagar hitam dekat meteran)')
        ->and(Address::buildFullAddress(null, null, null, null, null, 'Pagar hitam'))->toBe('');
});

it('menolak alamat tanpa nomor HP penerima', function () {
    alamatBuatPasar();
    $this->actingAs(alamatCustomer(), 'sanctum')
        ->postJson('/api/customer/addresses', alamatPayload(['recipient_phone' => null]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('recipient_phone');
});

it('menolak nomor HP penerima dengan format salah', function () {
    alamatBuatPasar();
    $this->actingAs(alamatCustomer(), 'sanctum')
        ->postJson('/api/customer/addresses', alamatPayload(['recipient_phone' => '12345']))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('recipient_phone');
});
