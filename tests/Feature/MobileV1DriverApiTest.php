<?php

use App\Enums\ApprovalStatus;
use App\Enums\DeliveryOrderStatus;
use App\Mail\DriverOtpMail;
use App\Models\Delivery;
use App\Models\DeliveryOrder;
use App\Models\DriverDocumentCheck;
use App\Models\DriverProfile;
use App\Models\Market;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

it('menjalankan alur OTP email, PIN, master data, upload media, dan pendaftaran 4 langkah', function () {
    Storage::fake('public');
    Mail::fake();

    $this->getJson('/api/v1/master/regions')->assertOk()->assertJsonPath('success', true);
    $this->getJson('/api/v1/master/vehicle-config')->assertOk()->assertJsonPath('data.minVehicleYear', 2014);

    $this->postJson('/api/v1/auth/otp/request', ['email' => 'budi@example.com'])
        ->assertOk()
        ->assertJsonPath('data.sentTo', 'budi@example.com');

    $sentCode = null;
    Mail::assertSent(DriverOtpMail::class, function (DriverOtpMail $mail) use (&$sentCode) {
        $sentCode = $mail->code;

        return $mail->hasTo('budi@example.com');
    });

    $verifyRes = $this->postJson('/api/v1/auth/otp/verify', [
        'email' => 'budi@example.com',
        'code' => $sentCode,
    ])->assertOk();

    $token = $verifyRes->json('data.accessToken');
    expect($token)->not->toBeEmpty();
    expect($verifyRes->json('data.registrationStatus'))->toBe('unregistered');

    $this->withToken($token)
        ->postJson('/api/v1/auth/pin', ['pin' => '123456'])
        ->assertOk()
        ->assertJsonPath('data.pinSet', true);

    $upload = $this->withToken($token)
        ->post('/api/v1/media/upload', [
            'file' => UploadedFile::fake()->image('ktp.jpg'),
            'category' => 'ktp',
        ])->assertOk();

    $url = $upload->json('data.url');

    $reg = $this->withToken($token)->postJson('/api/v1/driver/registration', [
        'personal' => [
            'fullName' => 'Budi Santoso',
            'email' => 'budi@example.com',
            'phone' => '81234567890',
            'bankAccount' => '5410982312',
            'gender' => 'male',
            'birthDate' => '08/12/1994',
            'address' => 'Jl. Alfa Indah Raya No. 10',
            'region' => 'Pasar Alfa Indah, Kembangan & Sekitarnya',
            'agreedToTerms' => true,
        ],
        'identity' => [
            'nik' => '3173080812940001',
            'ktpUrl' => $url,
            'selfieUrl' => $url,
        ],
        'sim' => [
            'simNumber' => '123456789012',
            'simExpiry' => '31/12/2030',
            'simPhotoUrl' => $url,
        ],
        'vehicle' => [
            'brand' => 'Honda',
            'model' => 'Vario 160 CBS',
            'plate' => 'B 4821 TZF',
            'color' => 'Hitam',
            'year' => '2022',
            'vehiclePhotoUrl' => $url,
            'stnkPhotoUrl' => $url,
        ],
    ])->assertCreated();

    expect($reg->json('data.reviewStatus'))->toBe('pending');

    $this->withToken($token)
        ->getJson('/api/v1/driver/registration/status')
        ->assertOk()
        ->assertJsonPath('data.reviewStatus', 'pending');

    $profile = DriverProfile::query()->firstOrFail();
    $profile->update(['approval_status' => ApprovalStatus::Revision->value]);
    $profile->documentChecks()->where('item', DriverDocumentCheck::ITEM_SIM)->update([
        'status' => DriverDocumentCheck::STATUS_INVALID,
        'note' => 'Foto buram',
    ]);

    $this->withToken($token)
        ->getJson('/api/v1/driver/registration/status')
        ->assertOk()
        ->assertJsonPath('data.reviewStatus', 'rejected')
        ->assertJsonCount(1, 'data.rejectedDocs');

    $this->withToken($token)
        ->postJson('/api/v1/driver/registration/revision', [
            'simPhotoUrl' => $url,
            'simNumber' => '123456789012',
            'simExpiry' => '31/12/2031',
        ])
        ->assertOk()
        ->assertJsonPath('data.reviewStatus', 'pending');

    $this->withToken($token)->getJson('/api/v1/driver/sop')->assertOk()->assertJsonCount(4, 'data');
    $this->withToken($token)->postJson('/api/v1/driver/sop/acknowledge', ['agreed' => true])->assertOk();
});

it('menjalankan alur shift, batch order, pickup proof, delivering, complete, income, dan wallet', function () {
    $driverUser = User::factory()->create([
        'role' => User::ROLE_DRIVER,
        'phone' => '81299990001',
        'account_pin' => '123456',
        'transfer_pin' => '1234',
    ]);

    $profile = DriverProfile::factory()->create([
        'user_id' => $driverUser->user_id,
        'approval_status' => ApprovalStatus::Approved->value,
        'bank_account' => '5410982312',
        'bank_name' => 'BCA',
    ]);

    $market = Market::factory()->create([
        'latitude' => -6.226327,
        'longitude' => 106.754831,
    ]);

    $customer = User::factory()->create(['role' => User::ROLE_CUSTOMER]);
    $order = Order::factory()->create([
        'user_id' => $customer->user_id,
        'market_id' => $market->market_id,
        'order_number' => 'BP-101',
        'shipping_latitude' => -6.236327,
        'shipping_longitude' => 106.754831,
        'delivery_fee' => 10000,
        'total_weight_grams' => 5000,
        'status' => Order::STATUS_READY_FOR_DELIVERY,
    ]);

    $delivery = Delivery::factory()->create([
        'driver_profile_id' => $profile->driver_profile_id,
        'delivery_number' => 'BATCH-TEST-01',
    ]);

    DeliveryOrder::factory()->create([
        'delivery_id' => $delivery->delivery_id,
        'order_id' => $order->order_id,
        'status' => DeliveryOrderStatus::Pending->value,
        'assigned_at' => now(),
    ]);

    $token = $driverUser->createToken('test')->plainTextToken;

    $this->withToken($token)
        ->patchJson('/api/v1/driver/status', [
            'isOnline' => true,
            'latitude' => -6.226327,
            'longitude' => 106.754831,
        ])
        ->assertOk()
        ->assertJsonPath('data.isOnline', true);

    $this->withToken($token)
        ->getJson('/api/v1/orders/active')
        ->assertOk()
        ->assertJsonPath('data.batchId', 'BATCH-TEST-01');

    $this->withToken($token)
        ->postJson('/api/v1/orders/batches/BATCH-TEST-01/accept', ['orderIds' => ['BP-101']])
        ->assertOk()
        ->assertJsonPath('data.status', 'accepted');

    $this->withToken($token)
        ->postJson('/api/v1/orders/BP-101/pickup-proof', [
            'proofUrl' => 'https://example.com/storage/delivery-proofs/pickup_proof/a.jpg',
        ])
        ->assertOk()
        ->assertJsonPath('data.status', 'picked_up');

    $this->withToken($token)
        ->patchJson('/api/v1/orders/batches/BATCH-TEST-01/delivering')
        ->assertOk()
        ->assertJsonPath('data.status', 'delivering');

    $complete = $this->withToken($token)
        ->postJson('/api/v1/orders/BP-101/complete', [
            'handoverProofUrl' => 'https://example.com/storage/delivery-proofs/handover_proof/b.jpg',
            'sopConfirmed' => true,
        ])
        ->assertOk()
        ->assertJsonPath('data.status', 'completed');

    expect($complete->json('data.walletBalance'))->toBeGreaterThan(0);

    $this->withToken($token)
        ->getJson('/api/v1/driver/income/summary')
        ->assertOk()
        ->assertJsonPath('data.total', $complete->json('data.commissionEarned'));

    $topup = $this->withToken($token)
        ->postJson('/api/v1/driver/wallet/topup', ['amount' => 50000, 'method' => 'bca'])
        ->assertCreated();

    $txId = $topup->json('data.txId');

    $this->withToken($token)
        ->getJson("/api/v1/driver/wallet/topup/{$txId}/status")
        ->assertOk()
        ->assertJsonPath('data.status', 'paid');

    $this->withToken($token)
        ->postJson('/api/v1/driver/wallet/bank-lookup', [
            'bankId' => 'bca',
            'accountNumber' => '5410982312',
        ])
        ->assertOk()
        ->assertJsonPath('data.ownerName', strtoupper($driverUser->name));

    $this->withToken($token)
        ->postJson('/api/v1/driver/wallet/transfer', [
            'idempotencyKey' => 'TRF-TEST-001',
            'bankId' => 'bca',
            'accountNumber' => '5410982312',
            'ownerName' => strtoupper($driverUser->name),
            'amount' => 20000,
            'pin' => '1234',
        ])
        ->assertOk()
        ->assertJsonPath('data.status', 'success');

    $this->withToken($token)->getJson('/api/v1/driver/profile')->assertOk();
    $this->withToken($token)->patchJson('/api/v1/driver/preferences', ['autoAccept' => true])
        ->assertOk()
        ->assertJsonPath('data.autoAccept', true);
});

it('mengizinkan pendaftaran driver v1 tanpa token dan menonaktifkan endpoint driver lama', function () {
    $this->postJson('/api/driver/register', [])->assertNotFound();

    $response = $this->postJson('/api/v1/driver/registration', [
        'personal' => [
            'fullName' => 'Andi Wijaya',
            'email' => 'andi@example.com',
            'phone' => '81234567891',
            'bankAccount' => '5410982312',
            'gender' => 'male',
            'birthDate' => '08/12/1994',
            'address' => 'Jl. Alfa Indah Raya No. 10',
            'region' => 'Pasar Alfa Indah, Kembangan & Sekitarnya',
            'agreedToTerms' => true,
        ],
        'identity' => [
            'nik' => '3173080812940002',
            'ktpUrl' => 'https://example.com/storage/ktp.jpg',
            'selfieUrl' => 'https://example.com/storage/selfie.jpg',
        ],
        'sim' => [
            'simNumber' => '123456789012',
            'simExpiry' => '31/12/2030',
            'simPhotoUrl' => 'https://example.com/storage/sim.jpg',
        ],
        'vehicle' => [
            'brand' => 'Honda',
            'model' => 'Vario 160 CBS',
            'plate' => 'B 4822 TZF',
            'color' => 'Hitam',
            'year' => 2022,
            'vehiclePhotoUrl' => 'https://example.com/storage/vehicle.jpg',
            'stnkPhotoUrl' => 'https://example.com/storage/stnk.jpg',
        ],
    ])->assertCreated();

    expect($response->json('success'))->toBeTrue();
    expect($response->json('data.reviewStatus'))->toBe('pending');
    expect(User::query()->where('email', 'andi@example.com')->exists())->toBeTrue();
    expect(DriverProfile::query()->count())->toBe(1);
});

it('berhasil merender dan mengirim OTP driver v1 menggunakan template mail customer-otp', function () {
    config()->set('mail.default', 'array');

    $this->postJson('/api/v1/auth/otp/request', [
        'email' => 'driver-otp@example.com',
    ])
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.sentTo', 'driver-otp@example.com');
});
