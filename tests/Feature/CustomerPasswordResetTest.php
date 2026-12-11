<?php

use App\Mail\CustomerPasswordResetMail;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;

function customerTerverifikasi(array $override = []): User
{
    return User::factory()->create(array_merge([
        'email' => 'siti@example.test',
        'email_verified_at' => now(),
        'password' => 'passwordlama1',
    ], $override));
}

/** Minta kode lupa password lalu ambil kodenya dari email yang terkirim. */
function mintaKodeReset(string $email = 'siti@example.test'): string
{
    Mail::fake();

    test()->postJson('/api/customer/password/forgot', ['email' => $email])->assertOk();

    $kode = '';
    Mail::assertSent(CustomerPasswordResetMail::class, function (CustomerPasswordResetMail $mail) use (&$kode) {
        $kode = $mail->code;

        return true;
    });

    return $kode;
}

it('mengirim kode pemulihan ke customer terverifikasi', function () {
    customerTerverifikasi();

    expect(mintaKodeReset())->toMatch('/^\d{6}$/');
});

it('tidak membocorkan email yang tidak terdaftar', function () {
    Mail::fake();

    $this->postJson('/api/customer/password/forgot', ['email' => 'tidakada@example.test'])
        ->assertOk()
        ->assertJsonPath('message', 'Jika email terdaftar, kode pemulihan dikirim.');

    Mail::assertNothingSent();
});

it('tidak mengirim kode untuk akun yang belum verifikasi', function () {
    customerTerverifikasi(['email_verified_at' => null]);
    Mail::fake();

    $this->postJson('/api/customer/password/forgot', ['email' => 'siti@example.test'])->assertOk();

    Mail::assertNothingSent();
});

it('mengganti kata sandi dengan kode benar dan mencabut token lama', function () {
    $user = customerTerverifikasi();
    $user->createToken('hp-lama');
    $kode = mintaKodeReset();

    $this->postJson('/api/customer/password/reset', [
        'email' => 'siti@example.test',
        'code' => $kode,
        'password' => 'passwordbaru1',
    ])->assertOk();

    $user->refresh();
    expect(Hash::check('passwordbaru1', $user->password))->toBeTrue()
        ->and($user->tokens()->count())->toBe(0);
});

it('menolak kode yang salah dan kata sandi tidak berubah', function () {
    $user = customerTerverifikasi();
    mintaKodeReset();

    $this->postJson('/api/customer/password/reset', [
        'email' => 'siti@example.test',
        'code' => '000000',
        'password' => 'passwordbaru1',
    ])->assertUnprocessable()->assertJsonValidationErrors('code');

    expect(Hash::check('passwordlama1', $user->fresh()->password))->toBeTrue();
});

it('kode hanya bisa dipakai sekali', function () {
    customerTerverifikasi();
    $kode = mintaKodeReset();
    $payload = ['email' => 'siti@example.test', 'code' => $kode, 'password' => 'passwordbaru1'];

    $this->postJson('/api/customer/password/reset', $payload)->assertOk();
    $this->postJson('/api/customer/password/reset', $payload)
        ->assertUnprocessable()
        ->assertJsonValidationErrors('code');
});

it('menolak kata sandi baru yang kurang dari 8 karakter', function () {
    customerTerverifikasi();
    $kode = mintaKodeReset();

    $this->postJson('/api/customer/password/reset', [
        'email' => 'siti@example.test',
        'code' => $kode,
        'password' => 'pendek',
    ])->assertUnprocessable()->assertJsonValidationErrors('password');
});

it('memeriksa kode tanpa menghabiskannya', function () {
    customerTerverifikasi();
    $kode = mintaKodeReset();

    $this->postJson('/api/customer/password/check', ['email' => 'siti@example.test', 'code' => $kode])
        ->assertOk();

    // kode yang sama masih berlaku untuk langkah reset
    $this->postJson('/api/customer/password/reset', [
        'email' => 'siti@example.test',
        'code' => $kode,
        'password' => 'passwordbaru1',
    ])->assertOk();
});

it('menolak kode yang salah saat pemeriksaan', function () {
    customerTerverifikasi();
    mintaKodeReset();

    $this->postJson('/api/customer/password/check', ['email' => 'siti@example.test', 'code' => '000000'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('code');
});
