<?php

namespace App\Http\Controllers\Api\Driver;

use App\Enums\ApprovalStatus;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Driver\LoginRequest;
use App\Http\Requests\Api\Driver\RegisterRequest;
use App\Http\Resources\DriverProfileResource;
use App\Mail\DriverOtpMail;
use App\Models\DriverDocument;
use App\Models\DriverProfile;
use App\Models\DriverVehicle;
use App\Models\OtpCode;
use App\Models\RefreshToken;
use App\Models\User;
use App\Services\DriverVerificationService;
use App\Support\ApiV1;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class AuthController extends Controller
{
    private const OTP_RESEND_SECONDS = 60;

    private const OTP_EXPIRES_SECONDS = 300;

    private const REFRESH_TTL_DAYS = 30;
    public function register(RegisterRequest $request): JsonResponse
    {
        $disk = Storage::disk('local');
        $storedPaths = [];

        try {
            $ktpPath = $request->file('ktp_photo')->store('driver-documents/ktp', 'local');
            $storedPaths[] = $ktpPath;

            $selfiePath = $request->file('selfie_photo')->store('driver-documents/selfie', 'local');
            $storedPaths[] = $selfiePath;

            $simPath = $request->file('sim_photo')->store('driver-documents/sim', 'local');
            $storedPaths[] = $simPath;

            $vehiclePath = $request->file('vehicle_photo')->store('driver-vehicles/vehicle', 'local');
            $storedPaths[] = $vehiclePath;

            $stnkPath = $request->file('stnk_photo')->store('driver-vehicles/stnk', 'local');
            $storedPaths[] = $stnkPath;

            $result = DB::transaction(function () use (
                $request,
                $ktpPath,
                $selfiePath,
                $simPath,
                $vehiclePath,
                $stnkPath,
            ) {
                $user = User::create([
                    'name' => $request->string('name')->toString(),
                    'email' => $request->string('email')->toString(),
                    'password' => $request->string('password')->toString(),
                    'phone' => $request->string('phone')->toString(),
                    'gender' => $request->string('gender')->toString(),
                    'birth_date' => $request->date('birth_date')->toDateString(),
                    'role' => UserRole::Driver->value,
                ]);

                $profile = DriverProfile::create([
                    'user_id' => $user->user_id,
                    'domicile_address' => $request->string('domicile_address')->toString(),
                    'is_available' => false,
                    'approval_status' => ApprovalStatus::Pending->value,
                ]);

                DriverDocument::create([
                    'driver_profile_id' => $profile->driver_profile_id,
                    'nik' => $request->string('nik')->toString(),
                    'ktp_photo' => $ktpPath,
                    'selfie_photo' => $selfiePath,
                    'sim_number' => $request->string('sim_number')->toString(),
                    'sim_photo' => $simPath,
                    'sim_expired_at' => $request->date('sim_expired_at')->toDateString(),
                ]);

                DriverVehicle::create([
                    'driver_profile_id' => $profile->driver_profile_id,
                    'vehicle_type' => $request->string('vehicle_type')->toString(),
                    'vehicle_brand' => $request->string('vehicle_brand')->toString(),
                    'vehicle_model' => $request->string('vehicle_model')->toString(),
                    'vehicle_plate' => strtoupper($request->string('vehicle_plate')->toString()),
                    'vehicle_color' => $request->string('vehicle_color')->toString(),
                    'production_year' => $request->integer('production_year'),
                    'vehicle_photo' => $vehiclePath,
                    'stnk_photo' => $stnkPath,
                ]);

                DriverVerificationService::pastikanPemeriksaan($profile);

                $token = $user->createToken($request->input('device_name', 'driver-app'))->plainTextToken;

                $profile->load('user');

                return [
                    'token' => $token,
                    'profile' => $profile,
                ];
            });

            return response()->json([
                'message' => 'Driver registered successfully',
                'token' => $result['token'],
                'driver' => DriverProfileResource::make($result['profile']),
            ], 201);
        } catch (Throwable $e) {
            if ($storedPaths !== []) {
                $disk->delete($storedPaths);
            }

            throw $e;
        }
    }

    public function login(LoginRequest $request): JsonResponse
    {
        $user = User::where('email', $request->string('email')->toString())->first();

        if (! $user || ! Hash::check($request->string('password')->toString(), $user->password)) {
            throw ValidationException::withMessages([
                'email' => ['Invalid credentials'],
            ]);
        }

        if (! $user->isDriver()) {
            return response()->json([
                'error_code' => 'UNAUTHORIZED_ROLE',
                'message' => 'User is not authorized as a driver',
            ], 403);
        }

        $token = $user->createToken($request->input('device_name', 'driver-app'))->plainTextToken;

        $profile = $user->driverProfile?->load('user');

        return response()->json([
            'message' => 'Login successful',
            'token' => $token,
            'driver' => $profile ? DriverProfileResource::make($profile) : null,
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        $user = $request->user();

        if (! $user->isDriver()) {
            return response()->json([
                'error_code' => 'UNAUTHORIZED_ROLE',
                'message' => 'Unauthorized',
            ], 403);
        }

        $profile = $user->driverProfile?->load(['user', 'document', 'vehicle', 'documentChecks']);

        return response()->json([
            'driver' => $profile ? DriverProfileResource::make($profile) : null,
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()?->delete();

        return response()->json([
            'message' => 'Logged out successfully',
        ]);
    }

    public function requestOtp(Request $request): JsonResponse
    {
        $request->validate([
            'email' => ['required', 'email', 'max:255'],
        ], [
            'email.email' => 'Format email tidak valid.',
        ]);

        $email = strtolower(trim($request->string('email')->toString()));

        $recent = OtpCode::query()
            ->where('email', $email)
            ->whereNull('verified_at')
            ->where('created_at', '>', now()->subSeconds(self::OTP_RESEND_SECONDS))
            ->latest('id')
            ->first();

        if ($recent !== null) {
            $retryAfter = (int) max(1, self::OTP_RESEND_SECONDS - $recent->created_at->diffInSeconds(now()));

            return ApiV1::error(
                'OTP_COOLDOWN',
                "Tunggu {$retryAfter} detik sebelum mengirim ulang OTP.",
                429,
            );
        }

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        OtpCode::query()->create([
            'email' => $email,
            'code' => $code,
            'expires_at' => now()->addSeconds(self::OTP_EXPIRES_SECONDS),
        ]);

        Mail::to($email)->send(new DriverOtpMail($code, (int) (self::OTP_EXPIRES_SECONDS / 60)));

        return ApiV1::ok([
            'sentTo' => $email,
            'resendAfterSeconds' => self::OTP_RESEND_SECONDS,
            'expiresInSeconds' => self::OTP_EXPIRES_SECONDS,
        ]);
    }

    public function verifyOtp(Request $request): JsonResponse
    {
        $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'code' => ['required', 'string', 'digits:6'],
        ]);

        $email = strtolower(trim($request->string('email')->toString()));
        $code = $request->string('code')->toString();

        $otp = OtpCode::query()
            ->where('email', $email)
            ->whereNull('verified_at')
            ->latest('id')
            ->first();

        if ($otp === null || $otp->code !== $code) {
            return ApiV1::error('INVALID_OTP', 'Kode OTP tidak valid.', 422);
        }

        if ($otp->expires_at->isPast()) {
            return ApiV1::error('OTP_EXPIRED', 'Kode OTP sudah kedaluwarsa.', 422);
        }

        $otp->update(['verified_at' => now()]);

        $user = User::query()->where('email', $email)->first();

        if ($user === null) {
            $user = User::query()->create([
                'name' => 'Driver ' . Str::before($email, '@'),
                'email' => $email,
                'role' => User::ROLE_DRIVER,
            ]);
        }

        if (! $user->isDriver()) {
            return ApiV1::error('FORBIDDEN', 'Akun ini bukan akun driver.', 403);
        }

        $tokens = $this->issueTokenPair($user);
        $profile = $user->driverProfile;

        $registrationStatus = 'unregistered';
        if ($profile !== null) {
            $registrationStatus = $profile->approval_status === ApprovalStatus::Revision->value
                ? ApprovalStatus::Rejected->value
                : $profile->approval_status;
        }

        return ApiV1::ok([
            'accessToken' => $tokens['accessToken'],
            'refreshToken' => $tokens['refreshToken'],
            'hasAccountPin' => $user->account_pin !== null,
            'registrationStatus' => $registrationStatus,
            'sopAcknowledged' => $profile?->sop_acknowledged_at !== null,
        ]);
    }

    public function refresh(Request $request): JsonResponse
    {
        $request->validate([
            'refreshToken' => ['required', 'string'],
        ]);

        $hash = hash('sha256', $request->string('refreshToken')->toString());
        $record = RefreshToken::query()
            ->with('user')
            ->where('token_hash', $hash)
            ->whereNull('revoked_at')
            ->first();

        if ($record === null || $record->expires_at->isPast() || $record->user === null) {
            return ApiV1::error('INVALID_REFRESH_TOKEN', 'Refresh token tidak valid atau kedaluwarsa.', 401);
        }

        $record->update(['revoked_at' => now()]);
        $tokens = $this->issueTokenPair($record->user);

        return ApiV1::ok($tokens);
    }

    public function savePin(Request $request): JsonResponse
    {
        $request->validate([
            'pin' => ['required', 'string', 'digits:6'],
            'transferPin' => ['nullable', 'string', 'digits:4'],
        ]);

        $user = $request->user();
        $updates = [
            'account_pin' => Hash::make($request->string('pin')->toString()),
        ];

        if ($request->filled('transferPin')) {
            $updates['transfer_pin'] = Hash::make($request->string('transferPin')->toString());
        } elseif ($user->transfer_pin === null) {
            $updates['transfer_pin'] = Hash::make(substr($request->string('pin')->toString(), 0, 4));
        }

        $user->update($updates);

        return ApiV1::ok([
            'pinSet' => true,
        ]);
    }

    public function logoutMobile(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user->driverProfile !== null) {
            $user->driverProfile->update(['is_available' => false]);
        }

        $user->currentAccessToken()?->delete();

        RefreshToken::query()
            ->where('user_id', $user->user_id)
            ->whereNull('revoked_at')
            ->update(['revoked_at' => now()]);

        return ApiV1::ok(null);
    }

    /**
     * @return array{accessToken: string, refreshToken: string}
     */
    private function issueTokenPair(User $user): array
    {
        $accessToken = $user->createToken('driver-mobile')->plainTextToken;
        $plainRefresh = Str::random(64);

        RefreshToken::query()->create([
            'user_id' => $user->user_id,
            'token_hash' => hash('sha256', $plainRefresh),
            'expires_at' => now()->addDays(self::REFRESH_TTL_DAYS),
        ]);

        return [
            'accessToken' => $accessToken,
            'refreshToken' => $plainRefresh,
        ];
    }
}
