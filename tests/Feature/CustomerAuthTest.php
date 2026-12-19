<?php

use App\Mail\CustomerOtpMail;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;

function payloadCustomer(array $override = []): array
{
    return array_merge([
        'name' => 'Siti Aminah',
        'email' => 'siti@example.test',
        'phone' => '081234500001',
        'password' => 'password123',
    ], $override);
}

/** Daftar lalu ambil kode OTP dari email yang terkirim. */
function daftarDanAmbilKode(array $override = []): string
{
    Mail::fake();

    test()->postJson('/api/customer/register', payloadCustomer($override))->assertCreated();

    $kode = '';
    Mail::assertSent(CustomerOtpMail::class, function (CustomerOtpMail $mail) use (&$kode) {
        $kode = $mail->code;

        return true;
    });

    return $kode;
}

it('mendaftar sebagai customer belum terverifikasi dan mengirim OTP', function () {
    $kode = daftarDanAmbilKode();

    expect($kode)->toMatch('/^\d{6}$/');

    $user = User::where('email', 'siti@example.test')->first();
    expect($user->role)->toBe('customer')
        ->and($user->email_verified_at)->toBeNull();
});

it('tidak membolehkan email atau telepon milik akun terverifikasi', function () {
    User::factory()->create([
        'email' => 'siti@example.test',
        'phone' => '081234500001',
        'email_verified_at' => now(),
    ]);

    $this->postJson('/api/customer/register', payloadCustomer())
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['email', 'phone']);
});

it('membolehkan daftar ulang selagi akun belum verifikasi dan menimpa datanya', function () {
    daftarDanAmbilKode();
    Cache::flush();

    $this->postJson('/api/customer/register', payloadCustomer(['name' => 'Siti Baru']))->assertCreated();

    expect(User::where('email', 'siti@example.test')->count())->toBe(1)
        ->and(User::where('email', 'siti@example.test')->value('name'))->toBe('Siti Baru');
});

it('memverifikasi OTP yang benar dan mengembalikan token', function () {
    $kode = daftarDanAmbilKode();

    $this->postJson('/api/customer/otp/verify', ['email' => 'siti@example.test', 'code' => $kode])
        ->assertOk()
        ->assertJsonPath('user.email_verified', true)
        ->assertJsonStructure(['token', 'user' => ['user_id', 'name', 'email', 'phone']]);

    expect(User::where('email', 'siti@example.test')->value('email_verified_at'))->not->toBeNull();
});

it('menolak OTP salah dan menghanguskan kode setelah 5 kali salah', function () {
    $kode = daftarDanAmbilKode();
    $salah = $kode === '000000' ? '111111' : '000000';

    foreach (range(1, 5) as $i) {
        $this->postJson('/api/customer/otp/verify', ['email' => 'siti@example.test', 'code' => $salah])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('code');
    }

    // Kode benar pun sudah hangus.
    $this->postJson('/api/customer/otp/verify', ['email' => 'siti@example.test', 'code' => $kode])
        ->assertUnprocessable();
});

it('membatasi kirim ulang OTP dengan jeda', function () {
    daftarDanAmbilKode();

    $this->postJson('/api/customer/otp/resend', ['email' => 'siti@example.test'])
        ->assertStatus(429);

    Cache::flush();

    $this->postJson('/api/customer/otp/resend', ['email' => 'siti@example.test'])->assertOk();
});

it('login lewat email atau telepon setelah terverifikasi', function () {
    User::factory()->create([
        'email' => 'siti@example.test',
        'phone' => '081234500001',
        'password' => 'password123',
        'email_verified_at' => now(),
    ]);

    $this->postJson('/api/customer/login', ['identifier' => 'SITI@example.test', 'password' => 'password123'])
        ->assertOk()->assertJsonStructure(['token']);

    $this->postJson('/api/customer/login', ['identifier' => '081234500001', 'password' => 'password123'])
        ->assertOk()->assertJsonStructure(['token']);

    $this->postJson('/api/customer/login', ['identifier' => '081234500001', 'password' => 'salah-banget'])
        ->assertUnprocessable();
});

it('menolak login bila email belum diverifikasi', function () {
    daftarDanAmbilKode();

    $this->postJson('/api/customer/login', ['identifier' => 'siti@example.test', 'password' => 'password123'])
        ->assertForbidden()
        ->assertJsonPath('error_code', 'EMAIL_NOT_VERIFIED');
});

it('menolak driver login lewat endpoint customer', function () {
    User::factory()->create([
        'email' => 'driver@example.test',
        'password' => 'password123',
        'role' => 'driver',
        'email_verified_at' => now(),
    ]);

    $this->postJson('/api/customer/login', ['identifier' => 'driver@example.test', 'password' => 'password123'])
        ->assertUnprocessable();
});

it('me hanya untuk customer', function () {
    $customer = User::factory()->create(['email_verified_at' => now()]);
    $driver = User::factory()->create(['role' => 'driver', 'email_verified_at' => now()]);

    $this->getJson('/api/customer/me')->assertUnauthorized();

    $this->actingAs($driver, 'sanctum')->getJson('/api/customer/me')->assertForbidden();

    $this->actingAs($customer, 'sanctum')->getJson('/api/customer/me')
        ->assertOk()->assertJsonPath('user.email', $customer->email);
});

it('logout menghapus token yang dipakai', function () {
    $customer = User::factory()->create(['email_verified_at' => now()]);
    $token = $customer->createToken('test')->plainTextToken;

    $this->withToken($token)->postJson('/api/customer/logout')->assertOk();

    expect($customer->tokens()->count())->toBe(0);
});