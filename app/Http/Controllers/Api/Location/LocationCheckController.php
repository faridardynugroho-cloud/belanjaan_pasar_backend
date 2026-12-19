<?php

namespace App\Http\Controllers\Api\Location;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Location\CheckLocationRequest;
use App\Services\MarketLocator;
use Illuminate\Http\JsonResponse;

class LocationCheckController extends Controller
{
    /**
     * Cek alamat sebelum customer mendaftar: pasar mana saja yang melayani titik ini.
     *
     * - markets kosong     -> serviceable=false (di luar jangkauan)
     * - 1 pasar            -> requires_choice=false, auto_selected_market_id terisi
     * - lebih dari 1 pasar -> requires_choice=true, customer yang memilih
     */
    public function __invoke(CheckLocationRequest $request, MarketLocator $locator): JsonResponse
    {
        $result = $locator->locate(
            (float) $request->input('latitude'),
            (float) $request->input('longitude'),
        );

        $markets = collect($result['markets']);

        return response()->json([
            'serviceable' => $markets->isNotEmpty(),
            'max_distance_km' => $result['max_distance_km'],
            'method' => $result['method'],
            'requires_choice' => $markets->count() > 1,
            'auto_selected_market_id' => $markets->count() === 1 ? $markets->first()['market']->market_id : null,
            'markets' => $markets->map(fn (array $item) => [
                'market_id' => $item['market']->market_id,
                'name' => $item['market']->name,
                'address' => $item['market']->address,
                'latitude' => (float) $item['market']->latitude,
                'longitude' => (float) $item['market']->longitude,
                'distance_km' => $item['distance_km'],
                'duration_min' => $item['duration_min'],
            ])->all(),
        ]);
    }
}