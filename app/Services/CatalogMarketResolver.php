<?php

namespace App\Services;

use App\Models\Market;
use Illuminate\Http\Exceptions\HttpResponseException;

/**
 * Menentukan pasar untuk katalog. Semua penentuan lewat MarketLocator,
 * tidak ada perhitungan jarak sendiri di sini.
 */
class CatalogMarketResolver
{
    public function __construct(private readonly MarketLocator $locator) {}

    /**
     * @return array{market: Market, distance_km: float, duration_min: ?int}
     *
     * @throws HttpResponseException 404 di luar jangkauan, 422 bila harus/salah memilih pasar
     */
    public function resolve(float $latitude, float $longitude, ?int $marketId = null): array
    {
        $items = collect($this->locator->locate($latitude, $longitude)['markets']);

        if ($items->isEmpty()) {
            $this->fail(404, 'OUT_OF_COVERAGE', 'Belum ada pasar aktif yang bisa melayani lokasi ini.');
        }

        if ($marketId !== null) {
            $dipilih = $items->first(fn (array $item) => (int) $item['market']->market_id === $marketId);

            if (! $dipilih) {
                $this->fail(422, 'MARKET_NOT_AVAILABLE', 'Pasar yang dipilih tidak melayani lokasi ini.', $items->all());
            }

            return $dipilih;
        }

        if ($items->count() === 1) {
            return $items->first();
        }

        $this->fail(422, 'MARKET_CHOICE_REQUIRED', 'Ada lebih dari satu pasar di sekitar lokasi ini, pilih salah satu.', $items->all());
    }

    /**
     * Ringkasan pasar yang dipakai di respons katalog.
     *
     * @param  array{market: Market, distance_km: float, duration_min: ?int}  $item
     * @return array{market_id: int, name: string, distance_km: float, duration_min: ?int}
     */
    public function summary(array $item): array
    {
        return [
            'market_id' => $item['market']->market_id,
            'name' => $item['market']->name,
            'distance_km' => $item['distance_km'],
            'duration_min' => $item['duration_min'],
        ];
    }

    /**
     * @param  list<array{market: Market, distance_km: float, duration_min: ?int}>|null  $items
     */
    private function fail(int $status, string $errorCode, string $message, ?array $items = null): never
    {
        $body = ['error_code' => $errorCode, 'message' => $message];

        if ($items !== null) {
            $body['markets'] = array_map(fn (array $item) => [
                'market_id' => $item['market']->market_id,
                'name' => $item['market']->name,
                'address' => $item['market']->address,
                'latitude' => (float) $item['market']->latitude,
                'longitude' => (float) $item['market']->longitude,
                'distance_km' => $item['distance_km'],
                'duration_min' => $item['duration_min'],
            ], $items);
        }

        throw new HttpResponseException(response()->json($body, $status));
    }
}