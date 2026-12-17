<?php

namespace App\Services;

use App\Exceptions\RewardException;
use App\Models\PointTransaction;
use App\Models\User;
use App\Models\UserVoucher;
use App\Models\Voucher;
use Illuminate\Support\Facades\DB;

class VoucherTukarService
{
    /**
     * Tukar poin dengan voucher. Baris voucher dikunci supaya kuota terakhir dan batas
     * per customer tidak bisa diterobos bersamaan; poin dipotong lewat PoinService dalam
     * transaksi yang sama, jadi kalau poin kurang, tidak ada yang tersimpan.
     */
    public static function tukar(User $user, int $voucherId): UserVoucher
    {
        return DB::transaction(function () use ($user, $voucherId) {
            $voucher = Voucher::whereKey($voucherId)->lockForUpdate()->first();

            if (! $voucher || $voucher->points_cost === null) {
                throw new RewardException('VOUCHER_NOT_FOUND', 'Voucher tidak ditemukan.', 404);
            }

            if (! $voucher->is_active || now()->lt($voucher->starts_at) || now()->gt($voucher->ends_at)) {
                throw new RewardException('VOUCHER_EXPIRED', 'Voucher ini sudah tidak berlaku.');
            }

            if (
                $voucher->quota !== null
                && UserVoucher::where('voucher_id', $voucher->getKey())->dihitung()->count() >= $voucher->quota
            ) {
                throw new RewardException('VOUCHER_SOLD_OUT', 'Kuota voucher ini sudah habis.');
            }

            // Batas per customer: penukaran voucher ini oleh user yang sama di periode berjalan
            // (periode baru dimulai tiap voucher dihidupkan lagi); kuota total tetap kumulatif.
            $sudahDitukar = UserVoucher::where('voucher_id', $voucher->getKey())
                ->where('user_id', $user->getKey())
                ->dihitung()
                ->when(
                    $voucher->period_started_at !== null,
                    fn($q) => $q->where('redeemed_at', '>=', $voucher->period_started_at),
                )
                ->count();

            if ($sudahDitukar >= $voucher->per_user_limit) {
                throw new RewardException(
                    'VOUCHER_LIMIT_REACHED',
                    'Kamu sudah mencapai batas penukaran voucher ini.',
                );
            }

            PoinService::kurangi(
                $user,
                (int) $voucher->points_cost,
                PointTransaction::TYPE_VOUCHER_REDEEM,
                "Tukar voucher {$voucher->name}",
            );

            return UserVoucher::create([
                'user_id' => $user->getKey(),
                'voucher_id' => $voucher->getKey(),
                'points_spent' => $voucher->points_cost,
                'redeemed_at' => now(),
            ]);
        });
    }
}
