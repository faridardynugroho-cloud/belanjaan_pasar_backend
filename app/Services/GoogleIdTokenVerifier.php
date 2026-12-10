<?php

namespace App\Services;

use Google\Auth\AccessToken;
use RuntimeException;
use Throwable;

class GoogleIdTokenVerifier
{
    /**
     * Verifikasi ID token Google. Mengembalikan data akun bila valid, null bila tidak.
     *
     * @return array{sub: string, email: string, name: string}|null
     */
    public function verify(string $idToken): ?array
    {
        $clientId = (string) config('services.google.client_id');

        if ($clientId === '') {
            throw new RuntimeException('GOOGLE_CLIENT_ID belum diisi di .env.');
        }

        try {
            $payload = (new AccessToken())->verify($idToken, ['audience' => $clientId]);
        } catch (Throwable $e) {
            report($e);

            return null;
        }

        if (! is_array($payload)) {
            return null;
        }

        $issuerValid = in_array($payload['iss'] ?? null, ['accounts.google.com', 'https://accounts.google.com'], true);
        $emailVerified = filter_var($payload['email_verified'] ?? false, FILTER_VALIDATE_BOOLEAN);

        if (! $issuerValid || ! $emailVerified || empty($payload['sub']) || empty($payload['email'])) {
            return null;
        }

        return [
            'sub' => (string) $payload['sub'],
            'email' => mb_strtolower((string) $payload['email']),
            'name' => (string) ($payload['name'] ?? ''),
        ];
    }
}