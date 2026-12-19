<?php

namespace App\Services;

use App\Mail\DriverOtpMail;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

class DriverOtpService
{
    public const LENGTH = 6;

    public const TTL_MINUTES = 10;

    public const MAX_ATTEMPTS = 5;

    public const RESEND_SECONDS = 60;

    /**
     * Kirim kode OTP baru ke email. Mengembalikan false bila masih dalam jeda kirim ulang.
     */
    public function send(string $email): bool
    {
        $email = Str::lower(trim($email));

        if (! Cache::add($this->cooldownKey($email), true, now()->addSeconds(self::RESEND_SECONDS))) {
            return false;
        }

        $code = str_pad((string) random_int(0, 10 ** self::LENGTH - 1), self::LENGTH, '0', STR_PAD_LEFT);

        Cache::put($this->codeKey($email), [
            'hash' => $this->hash($code),
            'attempts' => 0,
        ], now()->addMinutes(self::TTL_MINUTES));

        Mail::to($email)->send(new DriverOtpMail($code, self::TTL_MINUTES));

        return true;
    }

    /**
     * Cek kode. Kode hangus setelah benar dipakai atau setelah MAX_ATTEMPTS kali salah.
     */
    public function verify(string $email, string $code): bool
    {
        $email = Str::lower(trim($email));
        $key = $this->codeKey($email);
        $data = Cache::get($key);

        if (! $data) {
            return false;
        }

        if (hash_equals($data['hash'], $this->hash($code))) {
            Cache::forget($key);
            Cache::forget($this->cooldownKey($email));

            return true;
        }

        $data['attempts']++;

        if ($data['attempts'] >= self::MAX_ATTEMPTS) {
            Cache::forget($key);
        } else {
            Cache::put($key, $data, now()->addMinutes(self::TTL_MINUTES));
        }

        return false;
    }

    private function hash(string $code): string
    {
        return hash_hmac('sha256', $code, (string) config('app.key'));
    }

    private function codeKey(string $email): string
    {
        return 'driver-otp:' . $email;
    }

    private function cooldownKey(string $email): string
    {
        return 'driver-otp-cooldown:' . $email;
    }
}
