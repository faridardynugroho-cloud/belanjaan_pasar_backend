<?php

namespace App\Http\Controllers\Api\Customer;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Customer\LoginRequest;
use App\Http\Requests\Api\Customer\RegisterRequest;
use App\Http\Requests\Api\Customer\ResendOtpRequest;
use App\Http\Requests\Api\Customer\VerifyOtpRequest;
use App\Http\Resources\Marketplace\CustomerResource;
use App\Models\User;
use App\Services\CustomerOtpService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function __construct(private readonly CustomerOtpService $otp) {}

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