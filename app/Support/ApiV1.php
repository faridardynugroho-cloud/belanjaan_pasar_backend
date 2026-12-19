<?php

namespace App\Support;

use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Storage;

class ApiV1
{
    public static function ok(mixed $data = null, string $message = 'OK', int $status = 200): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => $message,
            'data' => $data,
        ], $status);
    }

    public static function error(
        string $code,
        string $message,
        int $status = 422,
        ?array $fields = null,
    ): JsonResponse {
        $error = [
            'code' => $code,
            'message' => $message,
        ];

        if ($fields !== null && $fields !== []) {
            $error['fields'] = $fields;
        }

        return response()->json([
            'success' => false,
            'error' => $error,
        ], $status);
    }

    /**
     * Normalize Indonesian phone number to mobile format: 9-12 digits starting with 8 (without 0 or +62).
     */
    public static function normalizePhone(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone) ?? '';

        if (str_starts_with($digits, '62')) {
            $digits = substr($digits, 2);
        } elseif (str_starts_with($digits, '0')) {
            $digits = substr($digits, 1);
        }

        return $digits;
    }

    /**
     * Parse date from DD/MM/YYYY or YYYY-MM-DD into Carbon.
     */
    public static function parseDate(string $value): Carbon
    {
        $trimmed = trim($value);

        if (preg_match('/^\d{2}\/\d{2}\/\d{4}$/', $trimmed) === 1) {
            return Carbon::createFromFormat('d/m/Y', $trimmed)->startOfDay();
        }

        return Carbon::parse($trimmed)->startOfDay();
    }

    /**
     * Convert a full storage URL or fileKey into a relative storage path.
     */
    public static function extractStoragePath(?string $urlOrKey): ?string
    {
        if ($urlOrKey === null || trim($urlOrKey) === '') {
            return null;
        }

        $value = trim($urlOrKey);

        if (filter_var($value, FILTER_VALIDATE_URL)) {
            $path = parse_url($value, PHP_URL_PATH) ?? '';
            $storagePrefix = '/storage/';
            if (str_starts_with($path, $storagePrefix)) {
                return ltrim(substr($path, strlen($storagePrefix)), '/');
            }

            return ltrim($path, '/');
        }

        return ltrim($value, '/');
    }

    /**
     * Convert a stored path or URL into a full public URL.
     */
    public static function toPublicUrl(?string $pathOrUrl): ?string
    {
        if ($pathOrUrl === null || trim($pathOrUrl) === '') {
            return null;
        }

        if (filter_var($pathOrUrl, FILTER_VALIDATE_URL)) {
            return $pathOrUrl;
        }

        return url(Storage::disk('public')->url(ltrim($pathOrUrl, '/')));
    }

    public static function formatDriverId(int $driverProfileId): string
    {
        return '#SM-DRV-' . str_pad((string) $driverProfileId, 5, '0', STR_PAD_LEFT);
    }
}
