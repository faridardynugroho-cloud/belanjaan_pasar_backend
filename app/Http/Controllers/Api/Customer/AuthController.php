<?php

namespace App\Http\Controllers\Api\Customer;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Customer\LoginRequest;
use App\Http\Requests\Api\Customer\RegisterRequest;
use App\Http\Requests\Api\Customer\ResendOtpRequest;
use App\Http\Requests\Api\Customer\VerifyOtpRequest;
use App\Http\Resources\Marketplace\CustomerResource;
use App\Http\Requests\Api\Customer\GoogleLoginRequest;
use App\Http\Requests\Api\Customer\ForgotPasswordRequest;
use App\Http\Requests\Api\Customer\ResetPasswordRequest;
use App\Http\Requests\Api\Customer\CheckResetCodeRequest;
use App\Services\PasswordResetOtpService;
use App\Services\GoogleIdTokenVerifier;
use Illuminate\Support\Str;
use App\Models\User;
use App\Services\CustomerOtpService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function __construct(
        private readonly CustomerOtpService $otp,
        private readonly PasswordResetOtpService $resetOtp,
    ) {}

    /** Daftar: akun dibuat belum terverifikasi, lalu kode OTP dikirim ke email. */
    public function register(RegisterRequest $request): JsonResponse
    {
        $data = $request->validated();

        // Pendaftaran ulang sebelum verifikasi: timpa data akun yang masih menggantung.
        $user = User::query()
            ->where('email', $data['email'])
            ->where('role', UserRole::Customer->value)
            ->whereNull('email_verified_at')
            ->first() ?? new User(['email' => $data['email'], 'role' => UserRole::Customer->value]);

        $user->fill([
            'name' => $data['name'],
            'phone' => $data['phone'],
            'password' => $data['password'],
        ])->save();

        $this->otp->send($user->email);

        return response()->json([
            'message' => 'Kode verifikasi dikirim ke email.',
            'email' => $user->email,
            'expires_in' => CustomerOtpService::TTL_MINUTES * 60,
            'resend_in' => CustomerOtpService::RESEND_SECONDS,
        ], 201);
    }

    /** Verifikasi OTP: tandai email terverifikasi dan langsung kembalikan token. */
    public function verifyOtp(VerifyOtpRequest $request): JsonResponse
    {
        $email = $request->string('email')->toString();

        $user = User::query()
            ->where('email', $email)
            ->where('role', UserRole::Customer->value)
            ->first();

        if (! $user || ! $this->otp->verify($email, $request->string('code')->toString())) {
            throw ValidationException::withMessages([
                'code' => ['Kode OTP salah atau sudah kedaluwarsa.'],
            ]);
        }

        if ($user->email_verified_at === null) {
            $user->forceFill(['email_verified_at' => now()])->save();
        }

        return response()->json([
            'message' => 'Email terverifikasi.',
            'token' => $user->createToken($request->input('device_name') ?: 'customer-app')->plainTextToken,
            'user' => CustomerResource::make($user),
        ]);
    }

    /** Kirim ulang OTP. Responsnya sama untuk email apa pun supaya akun tidak bisa ditebak. */
    public function resendOtp(ResendOtpRequest $request): JsonResponse
    {
        $email = $request->string('email')->toString();

        $ada = User::query()
            ->where('email', $email)
            ->where('role', UserRole::Customer->value)
            ->whereNull('email_verified_at')
            ->exists();

        if ($ada && ! $this->otp->send($email)) {
            return response()->json([
                'message' => 'Tunggu sebentar sebelum meminta kode lagi.',
                'resend_in' => CustomerOtpService::RESEND_SECONDS,
            ], 429);
        }

        return response()->json([
            'message' => 'Jika email terdaftar dan belum terverifikasi, kode baru dikirim.',
            'resend_in' => CustomerOtpService::RESEND_SECONDS,
        ]);
    }

    /** Lupa password: kirim kode ke email. Respons sama untuk email apa pun supaya akun tidak bisa ditebak. */
    public function forgotPassword(ForgotPasswordRequest $request): JsonResponse
    {
        $email = $request->string('email')->toString();

        $ada = User::query()
            ->where('email', $email)
            ->where('role', UserRole::Customer->value)
            ->whereNotNull('email_verified_at')
            ->exists();

        if ($ada) {
            $this->resetOtp->send($email);
        }

        return response()->json([
            'message' => 'Jika email terdaftar, kode pemulihan dikirim.',
            'expires_in' => CustomerOtpService::TTL_MINUTES * 60,
            'resend_in' => CustomerOtpService::RESEND_SECONDS,
        ]);
    }

    /** Cek kode lupa password saja (belum mengganti password), supaya app bisa lanjut ke layar password baru. */
    public function checkResetCode(CheckResetCodeRequest $request): JsonResponse
    {
        $email = $request->string('email')->toString();

        $user = User::query()
            ->where('email', $email)
            ->where('role', UserRole::Customer->value)
            ->whereNotNull('email_verified_at')
            ->first();

        if (! $user || ! $this->resetOtp->check($email, $request->string('code')->toString())) {
            throw ValidationException::withMessages([
                'code' => ['Kode salah atau sudah kedaluwarsa.'],
            ]);
        }

        return response()->json(['message' => 'Kode benar.']);
    }

    /** Reset password: kode benar -> kata sandi diganti dan semua sesi lama dicabut. */
    public function resetPassword(ResetPasswordRequest $request): JsonResponse
    {
        $email = $request->string('email')->toString();

        $user = User::query()
            ->where('email', $email)
            ->where('role', UserRole::Customer->value)
            ->whereNotNull('email_verified_at')
            ->first();

        if (! $user || ! $this->resetOtp->verify($email, $request->string('code')->toString())) {
            throw ValidationException::withMessages([
                'code' => ['Kode salah atau sudah kedaluwarsa.'],
            ]);
        }

        $user->password = $request->string('password')->toString();
        $user->save();

        // Semua HP yang masih login dengan kata sandi lama dikeluarkan
        $user->tokens()->delete();

        return response()->json(['message' => 'Kata sandi berhasil diubah. Silakan masuk.']);
    }

    public function login(LoginRequest $request): JsonResponse
    {
        $identifier = trim($request->string('identifier')->toString());
        $lewatEmail = str_contains($identifier, '@');

        $user = User::query()
            ->where('role', UserRole::Customer->value)
            ->where($lewatEmail ? 'email' : 'phone', $lewatEmail ? mb_strtolower($identifier) : $identifier)
            ->orderByRaw('email_verified_at is null')
            ->first();

        if (! $user || ! Hash::check($request->string('password')->toString(), $user->password)) {
            throw ValidationException::withMessages([
                'identifier' => ['Email/nomor telepon atau kata sandi salah.'],
            ]);
        }

        if ($user->email_verified_at === null) {
            return response()->json([
                'error_code' => 'EMAIL_NOT_VERIFIED',
                'message' => 'Email belum diverifikasi.',
                'email' => $user->email,
            ], 403);
        }

        return response()->json([
            'message' => 'Login berhasil.',
            'token' => $user->createToken($request->input('device_name') ?: 'customer-app')->plainTextToken,
            'user' => CustomerResource::make($user),
        ]);
    }

    /** Masuk/daftar lewat Google: akun dibuat bila belum ada, email otomatis terverifikasi. */
    public function google(GoogleLoginRequest $request, GoogleIdTokenVerifier $google): JsonResponse
    {
        $profil = $google->verify($request->string('id_token')->toString());

        if (! $profil) {
            throw ValidationException::withMessages([
                'id_token' => ['Akun Google tidak dapat diverifikasi. Coba lagi.'],
            ]);
        }

        $user = User::query()->where('google_id', $profil['sub'])->first()
            ?? User::query()->where('email', $profil['email'])->first();

        if ($user && (! $user->isCustomer() || ($user->google_id && $user->google_id !== $profil['sub']))) {
            throw ValidationException::withMessages([
                'id_token' => ['Email ini tidak dapat dipakai masuk sebagai pelanggan.'],
            ]);
        }

        // Mode daftar: akun yang sudah terdaftar (email terverifikasi) tidak boleh "didaftarkan" lagi
        if ($user && $user->email_verified_at !== null && $request->input('mode') === 'register') {
            return response()->json([
                'error_code' => 'ACCOUNT_EXISTS',
                'message' => 'Akun Google ini sudah terdaftar. Silakan masuk.',
            ], 409);
        }

        if (! $user) {
            $user = new User([
                'name' => $profil['name'] !== '' ? $profil['name'] : Str::before($profil['email'], '@'),
                'email' => $profil['email'],
                'role' => UserRole::Customer->value,
            ]);
            // Kolom password wajib terisi; akun Google diberi kata sandi acak (bisa diganti lewat "lupa password").
            $user->password = Str::random(40);
        } elseif ($user->email_verified_at === null) {
            // Akun daftar-manual yang belum verifikasi bisa saja dibuat orang lain dengan email ini,
            // jadi kata sandi lamanya dibuang supaya tidak bisa dipakai masuk.
            $user->password = Str::random(40);
        }

        $user->google_id ??= $profil['sub'];
        $user->email_verified_at ??= now();
        $user->save();

        return response()->json([
            'message' => 'Login berhasil.',
            'token' => $user->createToken($request->input('device_name') ?: 'customer-app')->plainTextToken,
            'user' => CustomerResource::make($user),
            'is_new' => $user->wasRecentlyCreated,
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json([
            'user' => CustomerResource::make($request->user()),
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()?->delete();

        return response()->json(['message' => 'Berhasil keluar.']);
    }
}
