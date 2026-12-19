<?php

use App\Models\User;
use App\Services\GoogleIdTokenVerifier;
use Illuminate\Support\Facades\Hash;

function profilGoogle(array $override = []): array
{
    return array_merge(['sub' => 'google-123', 'email' => 'budi@example.test', 'name' => 'Budi Santoso'], $override);
}

/** Pura-pura Google menyatakan token valid (atau tidak valid bila null). */
function anggapGoogle(?array $profil): void
{
    test()->mock(GoogleIdTokenVerifier::class, function ($mock) use ($profil) {
        $mock->shouldReceive('verify')->andReturn($profil);
    });
}

it('mendaftarkan customer baru lewat Google dan langsung terverifikasi', function () {
    anggapGoogle(profilGoogle());

    $this->postJson('/api/customer/google', ['id_token' => 'apa-saja'])
        ->assertOk()
        ->assertJsonPath('is_new', true)
        ->assertJsonPath('user.email', 'budi@example.test')
        ->assertJsonPath('user.email_verified', true)
        ->assertJsonStructure(['token', 'user']);

    $user = User::where('email', 'budi@example.test')->first();
    expect($user->google_id)->toBe('google-123')
        ->and($user->role)->toBe('customer');
});

it('menautkan akun customer yang sudah ada ke Google', function () {
    User::factory()->create(['email' => 'budi@example.test', 'email_verified_at' => now(), 'google_id' => null]);
    anggapGoogle(profilGoogle());

    $this->postJson('/api/customer/google', ['id_token' => 'apa-saja'])
        ->assertOk()
        ->assertJsonPath('is_new', false);

    expect(User::where('email', 'budi@example.test')->count())->toBe(1)
        ->and(User::where('email', 'budi@example.test')->first()->google_id)->toBe('google-123');
});

it('membuang kata sandi akun daftar-manual yang belum verifikasi', function () {
    User::factory()->create(['email' => 'budi@example.test', 'email_verified_at' => null, 'password' => 'rahasia123']);
    anggapGoogle(profilGoogle());

    $this->postJson('/api/customer/google', ['id_token' => 'apa-saja'])->assertOk();

    $user = User::where('email', 'budi@example.test')->first();
    expect($user->email_verified_at)->not->toBeNull()
        ->and(Hash::check('rahasia123', $user->password))->toBeFalse();
});

it('menolak email milik admin', function () {
    User::factory()->create(['email' => 'budi@example.test', 'role' => 'admin', 'email_verified_at' => now()]);
    anggapGoogle(profilGoogle());

    $this->postJson('/api/customer/google', ['id_token' => 'apa-saja'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('id_token');
});

it('menolak token Google yang tidak valid', function () {
    anggapGoogle(null);

    $this->postJson('/api/customer/google', ['id_token' => 'palsu'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('id_token');
});

it('menolak daftar Google untuk akun yang sudah terdaftar', function () {
    User::factory()->create([
        'email' => 'budi@example.test',
        'email_verified_at' => now(),
        'google_id' => 'google-123',
    ]);
    anggapGoogle(profilGoogle());

    $this->postJson('/api/customer/google', ['id_token' => 'apa-saja', 'mode' => 'register'])
        ->assertStatus(409)
        ->assertJsonPath('error_code', 'ACCOUNT_EXISTS')
        ->assertJsonMissingPath('token');
});

it('tetap mendaftarkan akun Google baru pada mode daftar', function () {
    anggapGoogle(profilGoogle());

    $this->postJson('/api/customer/google', ['id_token' => 'apa-saja', 'mode' => 'register'])
        ->assertOk()
        ->assertJsonPath('is_new', true);
});
