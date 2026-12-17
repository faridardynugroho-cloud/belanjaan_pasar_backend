<?php

namespace App\Http\Controllers\Api\Customer;

use App\Http\Controllers\Controller;
use App\Http\Resources\Marketplace\UserVoucherResource;
use App\Http\Resources\Marketplace\VoucherResource;
use App\Models\Voucher;
use App\Services\VoucherTukarService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class VoucherController extends Controller
{
    /** Katalog "Tukar Poin": voucher berlaku yang punya harga poin, populer lebih dulu. */
    public function index(Request $request): AnonymousResourceCollection
    {
        $userId = $request->user()->getKey();
        return VoucherResource::collection(
            Voucher::bisaDitukar()
                ->withCount([
                    'userVouchers' => fn($q) => $q->dihitung(),
                    'userVouchers as ditukar_saya_count' => fn($q) => $q->dihitung()
                        ->where('user_id', $userId)
                        ->where(fn($w) => $w
                            ->whereNull('vouchers.period_started_at')
                            ->orWhereColumn('user_vouchers.redeemed_at', '>=', 'vouchers.period_started_at')),
                ])
                ->orderBy('points_cost')
                ->get(),
        );
    }

    /** "Voucher Saya": semua yang pernah ditukar, status diturunkan (aktif/terpakai/kedaluwarsa). */
    public function mine(Request $request): AnonymousResourceCollection
    {
        return UserVoucherResource::collection(
            $request->user()->userVouchers()
                ->with('voucher')
                ->orderByDesc('user_voucher_id')
                ->get(),
        );
    }

    public function redeem(Request $request, int $voucher): JsonResponse
    {
        $user = $request->user();
        $milik = VoucherTukarService::tukar($user, $voucher)->load('voucher');

        return response()->json([
            'data' => new UserVoucherResource($milik),
            'total_points' => (int) $user->points_balance,
        ], 201);
    }
}
