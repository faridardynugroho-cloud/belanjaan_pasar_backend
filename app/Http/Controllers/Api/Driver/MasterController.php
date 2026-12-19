<?php

namespace App\Http\Controllers\Api\Driver;

use App\Http\Controllers\Controller;
use App\Models\Market;
use App\Support\ApiV1;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Str;

class MasterController extends Controller
{
    public function regions(): JsonResponse
    {
        $markets = Market::query()
            ->where('is_active', true)
            ->orderBy('market_id')
            ->get();

        if ($markets->isNotEmpty()) {
            $data = $markets->map(fn (Market $market) => [
                'id' => 'reg-' . Str::slug($market->name),
                'name' => $market->name . ' & Sekitarnya',
            ])->values()->all();

            return ApiV1::ok($data);
        }

        return ApiV1::ok([
            ['id' => 'reg-kramat-jati', 'name' => 'Pasar Induk Kramat Jati & Sekitarnya'],
            ['id' => 'reg-alfa-indah', 'name' => 'Pasar Alfa Indah, Kembangan & Sekitarnya'],
        ]);
    }

    public function vehicleConfig(): JsonResponse
    {
        return ApiV1::ok([
            'brands' => ['Honda', 'Yamaha', 'Suzuki', 'Kawasaki', 'Vespa', 'Lainnya'],
            'minVehicleYear' => 2014,
        ]);
    }
}
