<?php

use App\Enums\ApprovalStatus;
use App\Enums\UserRole;
use App\Models\DriverDocumentCheck;
use App\Models\DriverProfile;
use App\Models\User;
use App\Services\DriverVerificationService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

function fakeRevisionPng(string $name): UploadedFile
{
    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');

    return UploadedFile::fake()->createWithContent($name, $png);
}

function registerDriverForRevision(array $overrides = []): array
{
    $payload = array_merge([
        'name' => 'Andi Driver',
        'email' => 'andi.revision@example.test',
        'password' => 'password123',
        'phone' => '081399990001',
        'gender' => 'male',
        'birth_date' => '1994-03-10',
        'domicile_address' => 'Jl. Pasar Minggu No. 5',
        'nik' => '3174010101940001',
        'ktp_photo' => fakeRevisionPng('ktp.png'),
        'selfie_photo' => fakeRevisionPng('selfie.png'),
        'sim_type' => 'C',
        'sim_number' => '940312345678',
        'sim_photo' => fakeRevisionPng('sim.png'),
        'sim_expired_at' => now()->addYears(2)->toDateString(),
        'vehicle_type' => 'Motor',
        'vehicle_brand' => 'Yamaha',
        'vehicle_model' => 'NMAX',
        'vehicle_plate' => 'B 9001 XYZ',
        'vehicle_color' => 'Putih',
        'production_year' => 2023,
        'vehicle_photo' => fakeRevisionPng('vehicle.png'),
        'stnk_photo' => fakeRevisionPng('stnk.png'),
    ], $overrides);

    test()->postJson('/api/driver/register', $payload)->assertCreated();

    $user = User::where('email', $payload['email'])->firstOrFail();

    return [$user, $user->driverProfile->load(['document', 'vehicle', 'documentChecks'])];
}

it('driver berstatus revision dapat memperbarui dokumen yang tidak valid dan mengajukan ulang verifikasi', function () {
    Storage::fake('public');

    [$driverUser, $profile] = registerDriverForRevision();
    $admin = User::factory()->create(['role' => UserRole::Admin->value]);

    $ktpCheck = $profile->documentChecks->firstWhere('item', DriverDocumentCheck::ITEM_KTP);
    $simCheck = $profile->documentChecks->firstWhere('item', DriverDocumentCheck::ITEM_SIM);

    DriverVerificationService::nilaiDokumen($admin, $ktpCheck, DriverDocumentCheck::STATUS_VALID);
    DriverVerificationService::nilaiDokumen($admin, $simCheck, DriverDocumentCheck::STATUS_INVALID, 'Foto SIM buram');
    DriverVerificationService::mintaPerbaikan($admin, $profile);

    $oldSimPath = $profile->document->sim_photo;
    $newExpiredDate = now()->addYears(4)->toDateString();

    $response = $this->actingAs($driverUser, 'sanctum')
        ->postJson('/api/driver/documents', [
            'sim_photo' => fakeRevisionPng('sim-new.png'),
            'sim_number' => '940399998888',
            'sim_expired_at' => $newExpiredDate,
        ]);

    $response->assertOk()
        ->assertJsonPath('driver.approval_status', ApprovalStatus::Pending->value)
        ->assertJsonPath('driver.document.sim_number', '940399998888')
        ->assertJsonPath('driver.document.sim_expired_at', $newExpiredDate);

    $profile->refresh()->load(['document', 'documentChecks']);

    expect($profile->approval_status)->toBe(ApprovalStatus::Pending->value)
        ->and($profile->document->sim_photo)->not->toBe($oldSimPath);

    Storage::disk('public')->assertMissing($oldSimPath);
    Storage::disk('public')->assertExists($profile->document->sim_photo);

    $refreshedKtp = $profile->documentChecks->firstWhere('item', DriverDocumentCheck::ITEM_KTP);
    $refreshedSim = $profile->documentChecks->firstWhere('item', DriverDocumentCheck::ITEM_SIM);

    expect($refreshedKtp->status)->toBe(DriverDocumentCheck::STATUS_VALID)
        ->and($refreshedSim->status)->toBe(DriverDocumentCheck::STATUS_PENDING)
        ->and($refreshedSim->note)->toBeNull()
        ->and($refreshedSim->checked_at)->toBeNull();
});

it('driver berstatus revision dapat memperbarui data kendaraan dan mengirim nik/plat miliknya sendiri tanpa konflik unik', function () {
    Storage::fake('public');

    [$driverUser, $profile] = registerDriverForRevision();
    registerDriverForRevision([
        'email' => 'driver.lain@example.test',
        'phone' => '081399990002',
        'nik' => '3174010101940002',
        'vehicle_plate' => 'B 8888 ABC',
    ]);

    $admin = User::factory()->create(['role' => UserRole::Admin->value]);
    $stnkCheck = $profile->documentChecks->firstWhere('item', DriverDocumentCheck::ITEM_STNK);
    DriverVerificationService::nilaiDokumen($admin, $stnkCheck, DriverDocumentCheck::STATUS_INVALID, 'Foto STNK terpotong');
    DriverVerificationService::mintaPerbaikan($admin, $profile);

    // Gagal jika menggunakan plat nomor milik driver lain
    $this->actingAs($driverUser, 'sanctum')
        ->postJson('/api/driver/documents', [
            'stnk_photo' => fakeRevisionPng('stnk-new.png'),
            'vehicle_plate' => 'b 8888 abc',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['vehicle_plate']);

    $oldStnkPath = $profile->vehicle->stnk_photo;

    // Sukses menggunakan plat nomor baru (di-uppercase) dan nik miliknya sendiri
    $this->actingAs($driverUser, 'sanctum')
        ->postJson('/api/driver/documents', [
            'nik' => '3174010101940001',
            'stnk_photo' => fakeRevisionPng('stnk-new.png'),
            'vehicle_plate' => 'b 7777 def',
            'domicile_address' => 'Jl. Kemang Raya No. 12',
        ])
        ->assertOk()
        ->assertJsonPath('driver.approval_status', ApprovalStatus::Pending->value)
        ->assertJsonPath('driver.domicile_address', 'Jl. Kemang Raya No. 12')
        ->assertJsonPath('driver.vehicle.vehicle_plate', 'B 7777 DEF');

    $profile->refresh()->load('vehicle');
    Storage::disk('public')->assertMissing($oldStnkPath);
    Storage::disk('public')->assertExists($profile->vehicle->stnk_photo);
});

it('gagal validasi jika dokumen yang ditandai tidak valid belum diperbarui atau payload kosong', function () {
    Storage::fake('public');

    [$driverUser, $profile] = registerDriverForRevision();
    $admin = User::factory()->create(['role' => UserRole::Admin->value]);

    $simCheck = $profile->documentChecks->firstWhere('item', DriverDocumentCheck::ITEM_SIM);
    DriverVerificationService::nilaiDokumen($admin, $simCheck, DriverDocumentCheck::STATUS_INVALID, 'Foto SIM buram');
    DriverVerificationService::mintaPerbaikan($admin, $profile);

    // Payload kosong
    $this->actingAs($driverUser, 'sanctum')
        ->postJson('/api/driver/documents', [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['documents']);

    // Hanya update domisili tanpa memperbaiki SIM yang invalid
    $this->actingAs($driverUser, 'sanctum')
        ->postJson('/api/driver/documents', [
            'domicile_address' => 'Jl. Baru No. 1',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['sim_photo']);

    expect($profile->fresh()->approval_status)->toBe(ApprovalStatus::Revision->value);
});

it('driver selain status revision dan user non-driver ditolak memperbarui dokumen', function () {
    Storage::fake('public');

    $this->postJson('/api/driver/documents', [])
        ->assertUnauthorized();

    $pendingDriver = DriverProfile::factory()->create(['approval_status' => ApprovalStatus::Pending->value]);
    $approvedDriver = DriverProfile::factory()->approved()->create();
    $rejectedDriver = DriverProfile::factory()->rejected()->create();
    $customer = User::factory()->create(['role' => UserRole::Customer->value]);

    foreach ([$pendingDriver, $approvedDriver, $rejectedDriver] as $driver) {
        $this->actingAs($driver->user, 'sanctum')
            ->postJson('/api/driver/documents', [
                'ktp_photo' => fakeRevisionPng('ktp.png'),
            ])
            ->assertUnprocessable()
            ->assertJsonPath('error_code', 'INVALID_STATUS');
    }

    $this->actingAs($customer, 'sanctum')
        ->postJson('/api/driver/documents', [
            'ktp_photo' => fakeRevisionPng('ktp.png'),
        ])
        ->assertForbidden()
        ->assertJsonPath('error_code', 'UNAUTHORIZED_ROLE');
});
