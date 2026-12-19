<?php

namespace App\Http\Controllers\Api\Driver;

use App\Enums\ApprovalStatus;
use App\Http\Controllers\Controller;
use App\Models\DriverDocument;
use App\Models\DriverDocumentCheck;
use App\Models\DriverProfile;
use App\Models\DriverVehicle;
use App\Models\DriverWallet;
use App\Models\User;
use App\Support\ApiV1;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class RegistrationController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $user = $request->user() ?? auth('sanctum')->user();

        if ($user !== null && $user->driverProfile !== null) {
            return ApiV1::error('ALREADY_REGISTERED', 'Pendaftaran driver sudah pernah dikirim.', 409);
        }

        $emailUniqueRule = $user !== null
            ? Rule::unique('users', 'email')->ignore($user->user_id, 'user_id')
            : Rule::unique('users', 'email');

        $phoneUniqueRule = $user !== null
            ? Rule::unique('users', 'phone')->ignore($user->user_id, 'user_id')
            : Rule::unique('users', 'phone');

        $validated = $request->validate([
            'personal.fullName' => ['required', 'string', 'max:255'],
            'personal.email' => [
                'required',
                'email',
                'max:255',
                $emailUniqueRule,
            ],
            'personal.phone' => [
                'required',
                'string',
                'regex:/^(?:\+?62|0)?8\d{8,11}$/',
                $phoneUniqueRule,
            ],
            'personal.bankAccount' => ['required', 'string', 'max:30'],
            'personal.gender' => ['required', 'in:male,female'],
            'personal.birthDate' => ['required', 'string'],
            'personal.address' => ['required', 'string', 'max:1000'],
            'personal.region' => ['required', 'string', 'max:255'],
            'personal.agreedToTerms' => ['required', 'accepted'],

            'identity.nik' => ['required', 'digits:16', Rule::unique('driver_documents', 'nik')],
            'identity.ktpUrl' => ['required', 'string'],
            'identity.selfieUrl' => ['required', 'string'],

            'sim.simNumber' => ['required', 'string', 'max:20'],
            'sim.simExpiry' => ['required', 'string'],
            'sim.simPhotoUrl' => ['required', 'string'],

            'vehicle.brand' => ['required', 'string', 'max:50'],
            'vehicle.model' => ['required', 'string', 'max:50'],
            'vehicle.plate' => ['required', 'string', 'max:20', Rule::unique('driver_vehicles', 'vehicle_plate')],
            'vehicle.color' => ['required', 'string', 'max:30'],
            'vehicle.year' => ['required', 'integer', 'min:2014', 'max:' . (now()->year + 1)],
            'vehicle.vehiclePhotoUrl' => ['required', 'string'],
            'vehicle.stnkPhotoUrl' => ['required', 'string'],
        ]);

        $birthDate = ApiV1::parseDate($validated['personal']['birthDate']);
        if ($birthDate->age < 17) {
            return ApiV1::error('VALIDATION_ERROR', 'Usia minimal pendaftar adalah 17 tahun.', 422, [
                'personal.birthDate' => ['Usia minimal 17 tahun.'],
            ]);
        }

        $simExpiry = ApiV1::parseDate($validated['sim']['simExpiry']);
        if ($simExpiry->lt(Carbon::today())) {
            return ApiV1::error('VALIDATION_ERROR', 'Masa berlaku SIM harus masih aktif.', 422, [
                'sim.simExpiry' => ['SIM sudah kedaluwarsa.'],
            ]);
        }

        $normalizedPhone = ApiV1::normalizePhone($validated['personal']['phone']);
        $plate = strtoupper(trim($validated['vehicle']['plate']));

        $profile = DB::transaction(function () use ($user, $validated, $normalizedPhone, $birthDate, $simExpiry, $plate) {
            $userAttributes = [
                'name' => $validated['personal']['fullName'],
                'email' => $validated['personal']['email'],
                'phone' => $normalizedPhone,
                'gender' => $validated['personal']['gender'],
                'birth_date' => $birthDate->format('Y-m-d'),
                'role' => User::ROLE_DRIVER,
            ];

            if ($user !== null) {
                $user->update($userAttributes);
            } else {
                $user = User::query()->create($userAttributes);
            }

            $profile = DriverProfile::query()->create([
                'user_id' => $user->user_id,
                'domicile_address' => $validated['personal']['address'],
                'bank_account' => $validated['personal']['bankAccount'],
                'bank_name' => 'BCA',
                'operational_region' => $validated['personal']['region'],
                'agreed_to_terms' => true,
                'is_available' => false,
                'approval_status' => ApprovalStatus::Pending->value,
            ]);

            DriverDocument::query()->create([
                'driver_profile_id' => $profile->driver_profile_id,
                'nik' => $validated['identity']['nik'],
                'ktp_photo' => ApiV1::extractStoragePath($validated['identity']['ktpUrl']),
                'selfie_photo' => ApiV1::extractStoragePath($validated['identity']['selfieUrl']),
                'sim_number' => $validated['sim']['simNumber'],
                'sim_photo' => ApiV1::extractStoragePath($validated['sim']['simPhotoUrl']),
                'sim_expired_at' => $simExpiry->format('Y-m-d'),
            ]);

            DriverVehicle::query()->create([
                'driver_profile_id' => $profile->driver_profile_id,
                'vehicle_type' => 'Motor',
                'vehicle_brand' => $validated['vehicle']['brand'],
                'vehicle_model' => $validated['vehicle']['model'],
                'vehicle_plate' => $plate,
                'vehicle_color' => $validated['vehicle']['color'],
                'production_year' => (int) $validated['vehicle']['year'],
                'vehicle_photo' => ApiV1::extractStoragePath($validated['vehicle']['vehiclePhotoUrl']),
                'stnk_photo' => ApiV1::extractStoragePath($validated['vehicle']['stnkPhotoUrl']),
            ]);

            foreach (DriverDocumentCheck::ITEMS as $item) {
                DriverDocumentCheck::query()->create([
                    'driver_profile_id' => $profile->driver_profile_id,
                    'item' => $item,
                    'status' => DriverDocumentCheck::STATUS_PENDING,
                ]);
            }

            $bankAcc = $validated['personal']['bankAccount'];
            $masked = 'BCA •••• ' . substr($bankAcc, -4);
            DriverWallet::query()->create([
                'driver_profile_id' => $profile->driver_profile_id,
                'balance' => 0,
                'main_account' => $masked . ' (' . $validated['personal']['fullName'] . ')',
                'owner_name' => $validated['personal']['fullName'],
            ]);

            return $profile;
        });

        $regId = 'REG-' . $profile->created_at->format('Ymd') . '-' . str_pad((string) $profile->driver_profile_id, 3, '0', STR_PAD_LEFT);

        return ApiV1::ok([
            'registrationId' => $regId,
            'reviewStatus' => ApprovalStatus::Pending->value,
            'submittedAt' => $profile->created_at->utc()->toIso8601String(),
        ], 'OK', 201);
    }

    public function status(Request $request): JsonResponse
    {
        $profile = $request->user()->driverProfile()
            ->with(['document', 'vehicle', 'documentChecks'])
            ->first();

        if ($profile === null) {
            return ApiV1::error('NOT_REGISTERED', 'Anda belum mengirimkan pendaftaran driver.', 404);
        }

        $checks = $profile->documentChecks->keyBy('item');

        $identityDone = $checks->get('ktp')?->status === 'valid' && $checks->get('selfie')?->status === 'valid';
        $licenseDone = $checks->get('sim')?->status === 'valid';
        $vehicleDone = $checks->get('vehicle')?->status === 'valid' && $checks->get('stnk')?->status === 'valid';

        $reviewItems = [
            [
                'id' => 'personal',
                'title' => 'Data Pribadi',
                'description' => 'Terisi lengkap & tervalidasi sistem',
                'status' => 'done',
            ],
            [
                'id' => 'identity',
                'title' => 'Dokumen Identitas',
                'description' => $identityDone ? 'Terverifikasi' : 'Sedang diperiksa',
                'status' => $identityDone ? 'done' : 'queue',
            ],
            [
                'id' => 'license',
                'title' => 'Dokumen SIM',
                'description' => $licenseDone ? 'Terverifikasi' : 'Pengecekan masa aktif & legalitas',
                'status' => $licenseDone ? 'done' : ($identityDone ? 'queue' : 'waiting'),
            ],
            [
                'id' => 'vehicle',
                'title' => 'Kendaraan & STNK Motor',
                'description' => $vehicleDone ? 'Terverifikasi' : 'Verifikasi fisik plat motor & Masa berlaku pajak',
                'status' => $vehicleDone ? 'done' : ($licenseDone ? 'queue' : 'waiting'),
            ],
        ];

        $rejectedDocs = [];
        foreach ($profile->documentChecks as $check) {
            if ($check->status !== DriverDocumentCheck::STATUS_INVALID) {
                continue;
            }

            $rejectedDocs[] = $this->mapRejectedDoc($check, $profile);
        }

        $reviewStatus = $profile->approval_status === ApprovalStatus::Revision->value
            ? ApprovalStatus::Rejected->value
            : $profile->approval_status;

        $isApproved = $profile->approval_status === ApprovalStatus::Approved->value;
        $isRejected = in_array($profile->approval_status, [ApprovalStatus::Revision->value, ApprovalStatus::Rejected->value], true);

        return ApiV1::ok([
            'reviewStatus' => $reviewStatus,
            'submittedAt' => $profile->created_at?->utc()->toIso8601String(),
            'estimatedCompletion' => 'Hari ini sebelum pukul 17:00 WIB',
            'adminNote' => $profile->rejection_reason ?? '',
            'driverId' => ApiV1::formatDriverId($profile->driver_profile_id),
            'approvedAt' => $isApproved ? $profile->reviewed_at?->utc()->toIso8601String() : null,
            'rejectedAt' => $isRejected ? $profile->reviewed_at?->utc()->toIso8601String() : null,
            'reviewItems' => $reviewItems,
            'rejectedDocs' => $rejectedDocs,
        ]);
    }

    public function revision(Request $request): JsonResponse
    {
        $profile = $request->user()->driverProfile()
            ->with(['document', 'vehicle', 'documentChecks'])
            ->first();

        if ($profile === null) {
            return ApiV1::error('NOT_REGISTERED', 'Profil driver tidak ditemukan.', 404);
        }

        if (! in_array($profile->approval_status, [ApprovalStatus::Revision->value, ApprovalStatus::Rejected->value], true)) {
            return ApiV1::error('INVALID_STATUS', 'Hanya pendaftaran yang perlu revisi yang dapat diperbarui.', 422);
        }

        $validated = $request->validate([
            'simPhotoUrl' => ['nullable', 'string'],
            'simNumber' => ['nullable', 'string', 'max:20'],
            'simExpiry' => ['nullable', 'string'],
            'stnkPhotoUrl' => ['nullable', 'string'],
            'vehiclePhotoUrl' => ['nullable', 'string'],
            'ktpUrl' => ['nullable', 'string'],
            'selfieUrl' => ['nullable', 'string'],
            'plate' => [
                'nullable',
                'string',
                'max:20',
                Rule::unique('driver_vehicles', 'vehicle_plate')
                    ->ignore($profile->vehicle?->driver_vehicle_id, 'driver_vehicle_id'),
            ],
            'taxExpiry' => ['nullable', 'string'],
        ]);

        DB::transaction(function () use ($profile, $validated): void {
            $docUpdates = [];
            if (! empty($validated['simPhotoUrl'])) {
                $docUpdates['sim_photo'] = ApiV1::extractStoragePath($validated['simPhotoUrl']);
            }
            if (! empty($validated['simNumber'])) {
                $docUpdates['sim_number'] = $validated['simNumber'];
            }
            if (! empty($validated['simExpiry'])) {
                $docUpdates['sim_expired_at'] = ApiV1::parseDate($validated['simExpiry'])->format('Y-m-d');
            }
            if (! empty($validated['ktpUrl'])) {
                $docUpdates['ktp_photo'] = ApiV1::extractStoragePath($validated['ktpUrl']);
            }
            if (! empty($validated['selfieUrl'])) {
                $docUpdates['selfie_photo'] = ApiV1::extractStoragePath($validated['selfieUrl']);
            }
            if ($docUpdates !== [] && $profile->document !== null) {
                $profile->document->update($docUpdates);
            }

            $vehUpdates = [];
            if (! empty($validated['stnkPhotoUrl'])) {
                $vehUpdates['stnk_photo'] = ApiV1::extractStoragePath($validated['stnkPhotoUrl']);
            }
            if (! empty($validated['vehiclePhotoUrl'])) {
                $vehUpdates['vehicle_photo'] = ApiV1::extractStoragePath($validated['vehiclePhotoUrl']);
            }
            if (! empty($validated['plate'])) {
                $vehUpdates['vehicle_plate'] = strtoupper(trim($validated['plate']));
            }
            if ($vehUpdates !== [] && $profile->vehicle !== null) {
                $profile->vehicle->update($vehUpdates);
            }

            $profileUpdates = [
                'approval_status' => ApprovalStatus::Pending->value,
                'rejection_reason' => null,
            ];
            if (! empty($validated['taxExpiry'])) {
                $profileUpdates['tax_expired_at'] = ApiV1::parseDate($validated['taxExpiry'])->format('Y-m-d');
            }
            $profile->update($profileUpdates);

            $profile->documentChecks()
                ->where('status', DriverDocumentCheck::STATUS_INVALID)
                ->update([
                    'status' => DriverDocumentCheck::STATUS_PENDING,
                    'note' => null,
                    'checked_at' => null,
                    'checked_by' => null,
                ]);
        });

        $ticket = '#REV-SM-' . now()->format('Ymd') . '-' . str_pad((string) $profile->driver_profile_id, 3, '0', STR_PAD_LEFT);

        return ApiV1::ok([
            'revisionTicket' => $ticket,
            'revisionSubmittedAt' => now()->utc()->toIso8601String(),
            'reviewStatus' => ApprovalStatus::Pending->value,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function mapRejectedDoc(DriverDocumentCheck $check, DriverProfile $profile): array
    {
        return match ($check->item) {
            DriverDocumentCheck::ITEM_SIM => [
                'id' => 'license',
                'auditTitle' => 'Dokumen SIM C',
                'rejectReason' => 'Perlu Perbaikan',
                'note' => $check->note ?? 'Harap unggah ulang foto SIM C yang jelas.',
                'previousFile' => basename((string) $profile->document?->sim_photo),
            ],
            DriverDocumentCheck::ITEM_STNK, DriverDocumentCheck::ITEM_VEHICLE => [
                'id' => 'vehicle',
                'auditTitle' => 'Data Kendaraan',
                'rejectReason' => 'Perlu Perbaikan',
                'note' => $check->note ?? 'Harap periksa kembali foto kendaraan/STNK.',
                'previousFile' => basename((string) ($check->item === DriverDocumentCheck::ITEM_STNK
                    ? $profile->vehicle?->stnk_photo
                    : $profile->vehicle?->vehicle_photo)),
            ],
            default => [
                'id' => 'identity',
                'auditTitle' => 'Dokumen Identitas',
                'rejectReason' => 'Perlu Perbaikan',
                'note' => $check->note ?? 'Harap unggah ulang foto identitas.',
                'previousFile' => basename((string) ($check->item === DriverDocumentCheck::ITEM_KTP
                    ? $profile->document?->ktp_photo
                    : $profile->document?->selfie_photo)),
            ],
        };
    }
}
