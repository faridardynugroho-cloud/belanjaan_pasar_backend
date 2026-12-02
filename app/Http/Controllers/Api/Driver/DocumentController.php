<?php

namespace App\Http\Controllers\Api\Driver;

use App\Enums\ApprovalStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Driver\UpdateDocumentsRequest;
use App\Http\Resources\DriverProfileResource;
use App\Services\DriverVerificationService;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

class DocumentController extends Controller
{
    /**
     * Memperbarui dokumen/data driver yang berstatus revision dan mengajukannya ulang untuk verifikasi admin.
     */
    public function update(Request $request): JsonResponse
    {
        $user = $request->user();

        if (! $user || ! $user->isDriver()) {
            return response()->json([
                'error_code' => 'UNAUTHORIZED_ROLE',
                'message' => 'Hanya driver yang dapat mengakses endpoint ini.',
            ], 403);
        }

        $profile = $user->driverProfile()->first();

        if (! $profile || $profile->approval_status !== ApprovalStatus::Revision->value) {
            return response()->json([
                'error_code' => 'INVALID_STATUS',
                'message' => 'Hanya pendaftaran dengan status revision yang dapat memperbarui dokumen.',
            ], 422);
        }

        /** @var UpdateDocumentsRequest $validatedRequest */
        $validatedRequest = app(UpdateDocumentsRequest::class);

        $disk = Storage::disk('public');
        $newPaths = [];
        $oldPaths = [];

        $photoMap = [
            'ktp_photo' => ['document', 'driver-documents/ktp'],
            'selfie_photo' => ['document', 'driver-documents/selfie'],
            'sim_photo' => ['document', 'driver-documents/sim'],
            'vehicle_photo' => ['vehicle', 'driver-vehicles/vehicle'],
            'stnk_photo' => ['vehicle', 'driver-vehicles/stnk'],
        ];

        try {
            $profile->load(['document', 'vehicle']);
            $document = $profile->document;
            $vehicle = $profile->vehicle;

            $documentUpdates = [];
            $vehicleUpdates = [];

            foreach ($photoMap as $field => [$target, $directory]) {
                if (! $validatedRequest->hasFile($field)) {
                    continue;
                }

                $path = $validatedRequest->file($field)->store($directory, 'public');
                $newPaths[] = $path;

                if ($target === 'document') {
                    if ($document?->{$field}) {
                        $oldPaths[] = $document->{$field};
                    }
                    $documentUpdates[$field] = $path;
                } else {
                    if ($vehicle?->{$field}) {
                        $oldPaths[] = $vehicle->{$field};
                    }
                    $vehicleUpdates[$field] = $path;
                }
            }

            foreach (['nik', 'sim_number'] as $field) {
                if ($validatedRequest->filled($field)) {
                    $documentUpdates[$field] = $validatedRequest->string($field)->toString();
                }
            }

            if ($validatedRequest->filled('sim_expired_at')) {
                $documentUpdates['sim_expired_at'] = $validatedRequest->date('sim_expired_at')->toDateString();
            }

            foreach (['vehicle_type', 'vehicle_brand', 'vehicle_model', 'vehicle_color'] as $field) {
                if ($validatedRequest->filled($field)) {
                    $vehicleUpdates[$field] = $validatedRequest->string($field)->toString();
                }
            }

            if ($validatedRequest->filled('vehicle_plate')) {
                $vehicleUpdates['vehicle_plate'] = strtoupper($validatedRequest->string('vehicle_plate')->toString());
            }

            if ($validatedRequest->filled('production_year')) {
                $vehicleUpdates['production_year'] = $validatedRequest->integer('production_year');
            }

            $updatedProfile = DB::transaction(function () use ($profile, $validatedRequest, $documentUpdates, $vehicleUpdates) {
                if ($validatedRequest->filled('domicile_address')) {
                    $profile->update([
                        'domicile_address' => $validatedRequest->string('domicile_address')->toString(),
                    ]);
                }

                if ($documentUpdates !== [] && $profile->document) {
                    $profile->document->update($documentUpdates);
                }

                if ($vehicleUpdates !== [] && $profile->vehicle) {
                    $profile->vehicle->update($vehicleUpdates);
                }

                return DriverVerificationService::ajukanUlang($profile);
            });

            if ($oldPaths !== []) {
                $disk->delete($oldPaths);
            }

            $updatedProfile->load(['user', 'document', 'vehicle', 'documentChecks']);

            return response()->json([
                'message' => 'Driver documents updated and resubmitted for verification',
                'driver' => DriverProfileResource::make($updatedProfile),
            ]);
        } catch (DomainException $e) {
            if ($newPaths !== []) {
                $disk->delete($newPaths);
            }

            return response()->json([
                'error_code' => 'INVALID_STATUS',
                'message' => $e->getMessage(),
            ], 422);
        } catch (Throwable $e) {
            if ($newPaths !== []) {
                $disk->delete($newPaths);
            }

            throw $e;
        }
    }
}
