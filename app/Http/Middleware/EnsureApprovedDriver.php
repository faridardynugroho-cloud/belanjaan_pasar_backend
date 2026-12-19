<?php

namespace App\Http\Middleware;

use App\Enums\ApprovalStatus;
use App\Support\ApiV1;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureApprovedDriver
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || ! $user->isDriver()) {
            if ($request->is('api/v1/*')) {
                return ApiV1::error('UNAUTHORIZED_ROLE', 'Hanya driver yang dapat mengakses endpoint ini.', 403);
            }

            return response()->json([
                'error_code' => 'UNAUTHORIZED_ROLE',
                'message' => 'Hanya driver yang dapat mengakses endpoint ini.',
            ], 403);
        }

        $profile = $user->driverProfile;

        if (! $profile || $profile->approval_status !== ApprovalStatus::Approved->value) {
            if ($request->is('api/v1/*')) {
                return ApiV1::error('DRIVER_NOT_APPROVED', 'Akun driver belum disetujui admin.', 403);
            }

            return response()->json([
                'error_code' => 'DRIVER_NOT_APPROVED',
                'message' => 'Akun driver belum disetujui admin.',
                'approval_status' => $profile?->approval_status,
            ], 403);
        }

        return $next($request);
    }
}
