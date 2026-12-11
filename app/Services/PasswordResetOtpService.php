<?php

namespace App\Services;

use App\Mail\CustomerPasswordResetMail;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

class PasswordResetOtpService
{
    /** Kirim kode reset. Mengembalikan false bila masih dalam jeda kirim ulang. */
    public function send(string $email): bool
    {
        $email = Str::lower($email);

        if (! Cache::add($this->cooldownKey($email), true, now()->addSeconds(CustomerOtpService::RESEND_SECONDS))) {
            return false;
        }

        $code = str_pad(
            (string) random_int(0, 10 ** CustomerOtpService::LENGTH - 1),
            CustomerOtpService::LENGTH,
            '0',
            STR_PAD_LEFT,
        );

        Cache::put($this->codeKey($email), [
            'hash' => $this->hash($code),
            'attempts' => 0,
        ], now()->addMinutes(CustomerOtpService::TTL_MINUTES));

        Mail::to($email)->send(new CustomerPasswordResetMail($code, CustomerOtpService::TTL_MINUTES));

        return true;
    }

    /** Cek kode. Hangus setelah benar dipakai atau setelah MAX_ATTEMPTS kali salah. */
        /** Cek kode. $consume=false hanya memeriksa (kode tetap berlaku untuk langkah reset). */
    public function verify(string $email, string $code, bool $consume = true): bool
    {
        $email = Str::lower($email);
        $key = $this->codeKey($email);
        $data = Cache::get($key);

        if (! $data) {
            return false;
        }

        if (hash_equals($data['hash'], $this->hash($code))) {
            if ($consume) {
                Cache::forget($key);
                Cache::forget($this->cooldownKey($email));
            }

            return true;
        }

        $data['attempts']++;

        if ($data['attempts'] >= CustomerOtpService::MAX_ATTEMPTS) {
            Cache::forget($key);
        } else {
            Cache::put($key, $data, now()->addMinutes(CustomerOtpService::TTL_MINUTES));
        }

        return false;
    }

    /** Hanya memeriksa kode, tanpa menghabiskannya. */
    public function check(string $email, string $code): bool
    {
        return $this->verify($email, $code, consume: false);
    }

    private function hash(string $code): string
    {
        return hash_hmac('sha256', $code, (string) config('app.key'));
    }

    private function codeKey(string $email): string
    {
        return 'customer-reset:'.$email;
    }

    private function cooldownKey(string $email): string
    {
        return 'customer-reset-cooldown:'.$email;
    }
}