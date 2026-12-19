<?php

namespace App\Services;

use App\Models\Market;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Menghitung jarak dan durasi TEMPUH (rute jalan) dari satu titik asal ke
 * beberapa pasar lewat Mapbox Matrix API, profile "driving".
 */
class MapboxMatrixClient
{
    /**
     * @param  Collection<int, Market>  $markets
     * @return array<int, array{distance_m: float, duration_s: float}> dikunci market_id; pasar tanpa rute tidak ikut
     *
     * @throws RuntimeException bila token kosong atau Mapbox gagal
     */
    public function fromOrigin(float $latitude, float $longitude, Collection $markets): array
    {
        $token = config('services.mapbox.token');

        if (! $token) {
            throw new RuntimeException('MAPBOX_TOKEN belum diisi.');
        }

        if ($markets->isEmpty()) {
            return [];
        }

        $markets = $markets->values();

        // Mapbox memakai urutan lng,lat. Indeks 0 = titik customer.
        $coordinates = collect([[$longitude, $latitude]])
            ->concat($markets->map(fn(Market $m) => [(float) $m->longitude, (float) $m->latitude]))
            ->map(fn(array $c) => $c[0] . ',' . $c[1])
            ->implode(';');

        $response = Http::timeout((int) config('services.mapbox.timeout'))
            ->get(rtrim(config('services.mapbox.base_url'), '/') . "/directions-matrix/v1/mapbox/driving/{$coordinates}", [
                'sources' => 0,
                'annotations' => 'distance,duration',
                'access_token' => $token,
            ]);

        if ($response->failed() || $response->json('code') !== 'Ok') {
            throw new RuntimeException(
                'Mapbox Matrix gagal: ' . $response->status() . ' ' . ($response->json('message') ?? $response->body())
            );
        }

        $distances = $response->json('distances.0', []);
        $durations = $response->json('durations.0', []);
        $result = [];

        foreach ($markets as $i => $market) {
            // Indeks 0 = titik customer sendiri, jadi pasar ke-i ada di i + 1.
            // null = tidak ada rute (mis. titik di seberang laut).
            $jarak = $distances[$i + 1] ?? null;
            $durasi = $durations[$i + 1] ?? null;

            if ($jarak === null || $durasi === null) {
                continue;
            }

            $result[$market->market_id] = [
                'distance_m' => (float) $jarak,
                'duration_s' => (float) $durasi,
            ];
        }

        return $result;
    }
}
