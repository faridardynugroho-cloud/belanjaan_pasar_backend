<?php

namespace App\Http\Controllers\Api\Driver;

use App\Events\DriverLocationUpdated;
use App\Http\Controllers\Controller;
use App\Models\DriverLocation;
use App\Support\ApiV1;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StatusController extends Controller
{
    public function updateStatus(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'isOnline' => ['required', 'boolean'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
        ]);

        $user = $request->user();
        $profile = $user->driverProfile;
        $profile->update([
            'is_available' => (bool) $validated['isOnline'],
        ]);

        if (isset($validated['latitude'], $validated['longitude'])) {
            $recordedAt = now();
            $location = DriverLocation::query()->updateOrCreate(
                ['user_id' => $user->user_id],
                [
                    'latitude' => $validated['latitude'],
                    'longitude' => $validated['longitude'],
                    'recorded_at' => $recordedAt,
                ],
            );

            DriverLocationUpdated::dispatch(
                $user->user_id,
                (float) $location->latitude,
                (float) $location->longitude,
                $recordedAt->toIso8601String(),
            );
        }

        return ApiV1::ok([
            'isOnline' => (bool) $profile->is_available,
            'updatedAt' => now()->utc()->toIso8601String(),
        ]);
    }

    public function updateLocation(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'heading' => ['nullable', 'numeric'],
            'speed' => ['nullable', 'numeric'],
            'timestamp' => ['nullable', 'string'],
        ]);

        $user = $request->user();
        $recordedAt = now();

        $location = DriverLocation::query()->updateOrCreate(
            ['user_id' => $user->user_id],
            [
                'latitude' => $validated['latitude'],
                'longitude' => $validated['longitude'],
                'recorded_at' => $recordedAt,
            ],
        );

        DriverLocationUpdated::dispatch(
            $user->user_id,
            (float) $location->latitude,
            (float) $location->longitude,
            $recordedAt->toIso8601String(),
        );

        return ApiV1::ok([
            'latitude' => (float) $location->latitude,
            'longitude' => (float) $location->longitude,
            'recordedAt' => $recordedAt->utc()->toIso8601String(),
        ]);
    }
}
