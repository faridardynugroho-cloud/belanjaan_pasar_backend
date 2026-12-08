<?php

namespace App\Services;

use App\Models\Market;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Mencari pasar yang melayani sebuah titik: jarak tempuh <= market.max_route_km.
 */
class MarketLocator
{
    public function __construct(private readonly MapboxMatrixClient $mapbox) {}

    /**
     * @return array{
     *     max_distance_km: float,
     *     method: 'route'|'straight_line',
     *     markets: list<array{market: Market, distance_km: float, duration_min: ?int}>
     * } pasar diurutkan dari yang jarak tempuhnya terdekat
     */
    public function locate(float $latitude, float $longitude): array
    {
        $max = (float) config('market.max_route_km');

        // Tahap 1: jarak jalan tidak mungkin lebih pendek dari garis lurus,
        // jadi yang garis lurusnya sudah > batas dibuang tanpa memanggil Mapbox.
        $candidates = Market::query()
            ->active()
            ->nearestTo($latitude, $longitude)
            ->limit((int) config('market.candidate_limit'))
            ->get()
            ->filter(fn(Market $m) => (float) $m->distance_km <= $max)
            ->values();

        if ($candidates->isEmpty()) {
            return ['max_distance_km' => $max, 'method' => 'route', 'markets' => []];
        }

        $cacheKey = sprintf(
            'market-locator:%s:%s:%s',
            round($latitude, 4),
            round($longitude, 4),
            $candidates->map(fn(Market $m) => $m->market_id . '@' . $m->latitude . ',' . $m->longitude)->implode('-'),
        );

        // Tahap 2: jarak tempuh sebenarnya.
        try {
            $routes = Cache::get($cacheKey);

            if ($routes === null) {
                $routes = $this->mapbox->fromOrigin($latitude, $longitude, $candidates);
                Cache::put($cacheKey, $routes, now()->addMinutes((int) config('market.cache_minutes')));
            }

            $method = 'route';
            $items = $candidates
                ->filter(fn(Market $m) => isset($routes[$m->market_id]))
                ->map(fn(Market $m) => [
                    'market' => $m,
                    'distance_km' => round($routes[$m->market_id]['distance_m'] / 1000, 2),
                    'duration_min' => (int) ceil($routes[$m->market_id]['duration_s'] / 60),
                ]);
        } catch (Throwable $e) {
            // Mapbox mati: pakai garis lurus supaya app tetap jalan. Tidak di-cache.
            Log::warning('MarketLocator fallback ke garis lurus: ' . $e->getMessage());

            $method = 'straight_line';
            $items = $candidates->map(fn(Market $m) => [
                'market' => $m,
                'distance_km' => round((float) $m->distance_km, 2),
                'duration_min' => null,
            ]);
        }

        return [
            'max_distance_km' => $max,
            'method' => $method,
            'markets' => $items
                ->filter(fn(array $i) => $i['distance_km'] <= $max)
                ->sortBy('distance_km')
                ->values()
                ->all(),
        ];
    }
}
