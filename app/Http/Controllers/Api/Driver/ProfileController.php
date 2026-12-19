<?php

namespace App\Http\Controllers\Api\Driver;

use App\Enums\ApprovalStatus;
use App\Enums\DeliveryOrderStatus;
use App\Http\Controllers\Controller;
use App\Models\DeliveryOrder;
use App\Models\DriverDocumentUpdateRequest;
use App\Support\ApiV1;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ProfileController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $user = $request->user();
        $profile = $user->driverProfile()
            ->with(['document', 'vehicle', 'documentUpdateRequests' => fn ($q) => $q->where('status', 'pending')])
            ->first();

        if ($profile === null) {
            return ApiV1::error('NOT_REGISTERED', 'Profil driver tidak ditemukan.', 404);
        }

        $pendingSim = $profile->documentUpdateRequests->firstWhere('type', 'sim_update');
        $pendingVehicleYear = $profile->documentUpdateRequests->firstWhere('type', 'vehicle_year_update');

        $successDeliveries = DeliveryOrder::query()
            ->whereHas('delivery', fn ($q) => $q->where('driver_profile_id', $profile->driver_profile_id))
            ->where('status', DeliveryOrderStatus::Completed->value)
            ->count();

        $simExpiry = $profile->document?->sim_expired_at;

        return ApiV1::ok([
            'driverId' => ApiV1::formatDriverId($profile->driver_profile_id),
            'name' => $user->name,
            'phone' => ApiV1::normalizePhone((string) $user->phone),
            'phoneActive' => true,
            'avatarUrl' => ApiV1::toPublicUrl($user->avatar_url),
            'autoAccept' => (bool) $profile->auto_accept,
            'vehicle' => $profile->vehicle ? [
                'brand' => $profile->vehicle->vehicle_brand,
                'model' => $profile->vehicle->vehicle_model,
                'color' => $profile->vehicle->vehicle_color,
                'plate' => $profile->vehicle->vehicle_plate,
                'year' => (string) $profile->vehicle->production_year,
            ] : null,
            'simStatus' => [
                'label' => 'SIM C Driver',
                'verified' => $profile->approval_status === ApprovalStatus::Approved->value,
                'simNumber' => $profile->document?->sim_number ?? '',
                'simExpiry' => $simExpiry?->format('d/m/Y') ?? '',
                'expiryYear' => $simExpiry?->format('Y') ?? '',
                'pending' => $pendingSim !== null,
            ],
            'vehicleYearPending' => $pendingVehicleYear !== null,
            'pendingSim' => $pendingSim?->payload,
            'pendingVehicleYear' => $pendingVehicleYear?->payload,
            'stats' => [
                'rating' => (float) $profile->rating_avg,
                'ratingCount' => (int) $profile->rating_count,
                'successDeliveries' => $successDeliveries,
            ],
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'name' => ['sometimes', 'string', 'min:3', 'max:255'],
            'phone' => [
                'sometimes',
                'string',
                'regex:/^(?:\+?62|0)?8\d{8,11}$/',
                Rule::unique('users', 'phone')->ignore($user->user_id, 'user_id'),
            ],
            'avatarUrl' => ['nullable', 'string'],
        ]);

        $updates = [];
        if (array_key_exists('name', $validated)) {
            $updates['name'] = $validated['name'];
        }
        if (array_key_exists('phone', $validated)) {
            $updates['phone'] = ApiV1::normalizePhone($validated['phone']);
        }
        if (array_key_exists('avatarUrl', $validated)) {
            $updates['avatar_url'] = $validated['avatarUrl']
                ? ApiV1::extractStoragePath($validated['avatarUrl'])
                : null;
        }

        if ($updates !== []) {
            $user->update($updates);
        }

        return $this->show($request);
    }

    public function updatePreferences(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'autoAccept' => ['required', 'boolean'],
        ]);

        $profile = $request->user()->driverProfile;
        $profile->update([
            'auto_accept' => (bool) $validated['autoAccept'],
        ]);

        return ApiV1::ok([
            'autoAccept' => (bool) $profile->auto_accept,
        ]);
    }

    public function updateVehicle(Request $request): JsonResponse
    {
        $profile = $request->user()->driverProfile()->with('vehicle')->first();

        if ($profile?->vehicle === null) {
            return ApiV1::error('NOT_FOUND', 'Data kendaraan tidak ditemukan.', 404);
        }

        $validated = $request->validate([
            'brand' => ['sometimes', 'string', 'max:50'],
            'model' => ['sometimes', 'string', 'max:50'],
            'plate' => [
                'sometimes',
                'string',
                'max:20',
                Rule::unique('driver_vehicles', 'vehicle_plate')
                    ->ignore($profile->vehicle->driver_vehicle_id, 'driver_vehicle_id'),
            ],
            'color' => ['sometimes', 'string', 'max:30'],
        ]);

        $updates = [];
        if (isset($validated['brand'])) {
            $updates['vehicle_brand'] = $validated['brand'];
        }
        if (isset($validated['model'])) {
            $updates['vehicle_model'] = $validated['model'];
        }
        if (isset($validated['plate'])) {
            $updates['vehicle_plate'] = strtoupper(trim($validated['plate']));
        }
        if (isset($validated['color'])) {
            $updates['vehicle_color'] = $validated['color'];
        }

        $profile->vehicle->update($updates);

        return ApiV1::ok([
            'brand' => $profile->vehicle->vehicle_brand,
            'model' => $profile->vehicle->vehicle_model,
            'color' => $profile->vehicle->vehicle_color,
            'plate' => $profile->vehicle->vehicle_plate,
            'year' => (string) $profile->vehicle->production_year,
        ]);
    }

    public function requestSimUpdate(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'simNumber' => ['required', 'string', 'max:20'],
            'simExpiry' => ['required', 'string'],
            'simPhotoUrl' => ['required', 'string'],
        ]);

        $simExpiry = ApiV1::parseDate($validated['simExpiry']);
        if ($simExpiry->lt(today())) {
            return ApiV1::error('VALIDATION_ERROR', 'Masa berlaku SIM harus masih aktif.', 422, [
                'simExpiry' => ['SIM sudah kedaluwarsa.'],
            ]);
        }

        $profile = $request->user()->driverProfile;
        $ticket = '#UPD-SIM-' . now()->format('Ymd') . '-' . str_pad((string) random_int(1, 999), 3, '0', STR_PAD_LEFT);

        $req = DriverDocumentUpdateRequest::query()->create([
            'driver_profile_id' => $profile->driver_profile_id,
            'ticket' => $ticket,
            'type' => 'sim_update',
            'payload' => [
                'simNumber' => $validated['simNumber'],
                'simExpiry' => $simExpiry->format('d/m/Y'),
                'simPhotoUrl' => ApiV1::extractStoragePath($validated['simPhotoUrl']),
            ],
            'status' => 'pending',
        ]);

        return ApiV1::ok([
            'ticket' => $req->ticket,
            'submittedAt' => $req->created_at->utc()->toIso8601String(),
            'status' => 'pending',
        ], 'OK', 202);
    }

    public function requestVehicleYearUpdate(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'year' => ['required', 'integer', 'min:2014', 'max:' . (now()->year + 1)],
            'stnkPhotoUrl' => ['required', 'string'],
        ]);

        $profile = $request->user()->driverProfile;
        $ticket = '#UPD-THN-' . now()->format('Ymd') . '-' . str_pad((string) random_int(1, 999), 3, '0', STR_PAD_LEFT);

        $req = DriverDocumentUpdateRequest::query()->create([
            'driver_profile_id' => $profile->driver_profile_id,
            'ticket' => $ticket,
            'type' => 'vehicle_year_update',
            'payload' => [
                'year' => (string) $validated['year'],
                'stnkPhotoUrl' => ApiV1::extractStoragePath($validated['stnkPhotoUrl']),
            ],
            'status' => 'pending',
        ]);

        return ApiV1::ok([
            'ticket' => $req->ticket,
            'submittedAt' => $req->created_at->utc()->toIso8601String(),
            'status' => 'pending',
        ], 'OK', 202);
    }
}
