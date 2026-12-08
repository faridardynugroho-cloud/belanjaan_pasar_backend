<?php

use App\Models\Market;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    config([
        'services.mapbox.token' => 'test-token',
        'market.max_route_km' => 7,
    ]);
});

/** Matrix API palsu: $jarakMeter berurutan sesuai pasar tujuan. */
function fakeMatrix(array $jarakMeter, array $durasiDetik = []): void
{
    Http::fake([
        'api.mapbox.com/directions-matrix/*' => Http::response([
            'code' => 'Ok',
            'distances' => [array_merge([0], $jarakMeter)],
            'durations' => [array_merge([0], $durasiDetik ?: array_map(fn($m) => $m / 5, $jarakMeter))],
        ]),
    ]);
}

it('di luar jangkauan: garis lurus sudah lewat 7 km tidak memanggil Mapbox', function () {
    Market::factory()->create(['latitude' => -6.2000000, 'longitude' => 106.8000000]);
    Http::fake();

    // ~11 km dari pasar
    $this->postJson('/api/location/check', ['latitude' => -6.3000000, 'longitude' => 106.8000000])
        ->assertOk()
        ->assertJsonPath('serviceable', false)
        ->assertJsonPath('markets', []);

    Http::assertNothingSent();
});

it('satu pasar dalam 7 km jarak tempuh dipilih otomatis', function () {
    $pasar = Market::factory()->create(['latitude' => -6.2000000, 'longitude' => 106.8000000]);
    fakeMatrix([5200]);

    $this->postJson('/api/location/check', ['latitude' => -6.2200000, 'longitude' => 106.8000000])
        ->assertOk()
        ->assertJsonPath('serviceable', true)
        ->assertJsonPath('method', 'route')
        ->assertJsonPath('requires_choice', false)
        ->assertJsonPath('auto_selected_market_id', $pasar->market_id)
        ->assertJsonPath('markets.0.distance_km', 5.2);
});

it('pasar dekat garis lurus tapi jarak tempuhnya lebih dari 7 km dibuang', function () {
    Market::factory()->create(['latitude' => -6.2000000, 'longitude' => 106.8000000]);
    fakeMatrix([9800]); // lewat jembatan/putar balik jauh

    $this->postJson('/api/location/check', ['latitude' => -6.2200000, 'longitude' => 106.8000000])
        ->assertOk()
        ->assertJsonPath('serviceable', false);
});

it('lebih dari satu pasar dalam 7 km: customer memilih, urut dari yang terdekat', function () {
    Market::factory()->create(['name' => 'Pasar Jauh', 'latitude' => -6.2150000, 'longitude' => 106.8000000]);
    Market::factory()->create(['name' => 'Pasar Dekat', 'latitude' => -6.2000000, 'longitude' => 106.8000000]);

    // Urutan tujuan di request = urutan garis lurus terdekat dari titik customer
    // (Pasar Dekat dulu, baru Pasar Jauh).
    $titik = ['latitude' => -6.2050000, 'longitude' => 106.8000000];
    fakeMatrix([3100, 6500]);

    $res = $this->postJson('/api/location/check', $titik)->assertOk();

    $res->assertJsonPath('serviceable', true)
        ->assertJsonPath('requires_choice', true)
        ->assertJsonPath('auto_selected_market_id', null)
        ->assertJsonCount(2, 'markets');

    $jarak = collect($res->json('markets'))->pluck('distance_km')->all();
    expect($jarak)->toBe(collect($jarak)->sort()->values()->all());
});

it('mengabaikan pasar nonaktif', function () {
    Market::factory()->create(['is_active' => false, 'latitude' => -6.2000000, 'longitude' => 106.8000000]);
    Http::fake();

    $this->postJson('/api/location/check', ['latitude' => -6.2000000, 'longitude' => 106.8000000])
        ->assertJsonPath('serviceable', false);

    Http::assertNothingSent();
});

it('jatuh ke garis lurus bila Mapbox gagal', function () {
    Market::factory()->create(['latitude' => -6.2000000, 'longitude' => 106.8000000]);
    Http::fake(['api.mapbox.com/*' => Http::response([], 500)]);

    $this->postJson('/api/location/check', ['latitude' => -6.2100000, 'longitude' => 106.8000000])
        ->assertOk()
        ->assertJsonPath('method', 'straight_line')
        ->assertJsonPath('serviceable', true)
        ->assertJsonPath('markets.0.duration_min', null);
});

it('memvalidasi koordinat', function () {
    $this->postJson('/api/location/check', ['latitude' => 200, 'longitude' => 'x'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['latitude', 'longitude']);
});
