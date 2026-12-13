<?php

namespace App\Services;

use App\Exceptions\RewardException;
use App\Models\DailyCheckin;
use App\Models\PointTransaction;
use App\Models\ProductReview;
use App\Models\User;
use App\Models\UserVoucher;
use App\Models\Voucher;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class PoinService
{
    /** Satu siklus klaim = 7 hari. */
    private const HARI_SIKLUS = 7;

    public static function tambah(
        User $user,
        int $jumlah,
        string $tipe,
        ?string $catatan = null,
        ?int $productReviewId = null,
    ): PointTransaction {
        return self::ubahSaldo($user, abs($jumlah), $tipe, $catatan, $productReviewId);
    }

    /** Melempar POINTS_INSUFFICIENT bila saldo kurang. */
    public static function kurangi(User $user, int $jumlah, string $tipe, ?string $catatan = null): PointTransaction
    {
        return self::ubahSaldo($user, -abs($jumlah), $tipe, $catatan, null);
    }

    /**
     * Satu-satunya pintu mengubah saldo. Baris user dikunci, jadi dua perubahan
     * bersamaan antre dan saldo tidak bisa minus atau salah hitung.
     */
    private static function ubahSaldo(
        User $user,
        int $selisih,
        string $tipe,
        ?string $catatan,
        ?int $productReviewId,
    ): PointTransaction {
        return DB::transaction(function () use ($user, $selisih, $tipe, $catatan, $productReviewId) {
            $row = User::whereKey($user->getKey())->lockForUpdate()->firstOrFail();
            $saldoBaru = (int) $row->points_balance + $selisih;

            if ($saldoBaru < 0) {
                throw new RewardException('POINTS_INSUFFICIENT', 'Poin kamu tidak cukup.');
            }

            $row->forceFill(['points_balance' => $saldoBaru])->save();

            // Samakan model milik pemanggil tanpa menandainya "berubah"
            $user->forceFill(['points_balance' => $saldoBaru])->syncOriginalAttribute('points_balance');

            return PointTransaction::create([
                'user_id' => $user->getKey(),
                'type' => $tipe,
                'product_review_id' => $productReviewId,
                'amount' => $selisih,
                'balance_after' => $saldoBaru,
                'note' => $catatan,
            ]);
        });
    }

    /**
     * Hadiah ulasan: satu kali per ulasan produk. Mengembalikan null bila ulasan
     * ini sudah pernah dihadiahi (UNIQUE di database menjaga hal yang sama).
     */
    public static function hadiahUlasan(User $user, ProductReview $review): ?PointTransaction
    {
        return DB::transaction(function () use ($user, $review) {
            // Kunci baris user dulu supaya dua permintaan bersamaan tidak sama-sama lolos
            User::whereKey($user->getKey())->lockForUpdate()->firstOrFail();

            if (PointTransaction::where('product_review_id', $review->getKey())->exists()) {
                return null;
            }

            return self::tambah(
                $user,
                (int) config('poin.hadiah_ulasan'),
                PointTransaction::TYPE_REVIEW_REWARD,
                'Ulasan produk',
                $review->getKey(),
            );
        });
    }

    /**
     * Keadaan klaim harian untuk layar Poin.
     *
     * Siklus 7 hari berjalan mengikuti kalender (WIB) sejak klaim pertama user dan
     * terus berulang. Belum pernah klaim: hari ini = hari ke-1. Setiap hari dalam
     * siklus berstatus: terklaim | siap (hari ini, belum diklaim) | terlewat (sudah lewat,
     * tidak bisa diklaim) | besok | terkunci.
     */
    public static function status(User $user): array
    {
        $zona = config('poin.timezone');
        $sekarang = now($zona);
        $hariIni = $sekarang->copy()->startOfDay();

        $pertama = DailyCheckin::where('user_id', $user->getKey())->min('claim_date');
        $awal = $pertama ? Carbon::parse($pertama, $zona)->startOfDay() : $hariIni->copy();

        // Selisih hari bulat (WIB tidak punya DST, jadi aman dihitung dari detik)
        $selisih = max(0, intdiv($hariIni->timestamp - $awal->timestamp, 86400));
        $hariKe = ($selisih % self::HARI_SIKLUS) + 1;
        $awalSiklus = $hariIni->copy()->subDays($hariKe - 1);

        $diklaim = DailyCheckin::where('user_id', $user->getKey())
            ->whereBetween('claim_date', [
                $awalSiklus->toDateString(),
                $awalSiklus->copy()->addDays(self::HARI_SIKLUS - 1)->toDateString(),
            ])
            ->pluck('claim_date')
            ->map(fn ($tanggal) => Carbon::parse($tanggal)->toDateString())
            ->all();

        $besok = $hariIni->copy()->addDay();
        $hari = [];

        foreach (config('poin.hadiah_harian') as $hadiah) {
            $tanggal = $awalSiklus->copy()->addDays($hadiah['hari'] - 1);

            $status = match (true) {
                in_array($tanggal->toDateString(), $diklaim, true) => 'terklaim',
                $tanggal->lt($hariIni) => 'terlewat',
                $tanggal->equalTo($hariIni) => 'siap',
                $tanggal->equalTo($besok) => 'besok',
                default => 'terkunci',
            };

            $hari[] = [
                'day' => $hadiah['hari'],
                'points' => $hadiah['poin'],
                'note' => $hadiah['keterangan'] ?? null,
                'bonus' => (bool) ($hadiah['bonus'] ?? false),
                'date' => $tanggal->toDateString(),
                'status' => $status,
            ];
        }

        $sudahHariIni = $hari[$hariKe - 1]['status'] === 'terklaim';
        $menit = $sekarang->hour * 60 + $sekarang->minute;

        return [
            'total_points' => (int) $user->points_balance,
            'today_day' => $hariKe,
            'tomorrow_day' => $hariKe >= self::HARI_SIKLUS ? 1 : $hariKe + 1,
            'phase' => $sudahHariIni ? 'sudah' : 'bisa',    // bisa | sudah
            'claimed_days' => count($diklaim),
            'last_claim_date' => DailyCheckin::where('user_id', $user->getKey())->max('claim_date'),
            // menit sampai hari berikutnya (tengah malam WIB); hanya saat hari ini sudah diklaim
            'next_claim_in_minutes' => $sudahHariIni ? 1440 - $menit : null,
            'days' => $hari,
        ];
    }

    /** Klaim hadiah hari ini saja. Baris user dikunci, jadi klaim ganda tidak mungkin. */
    public static function klaimHarian(User $user): array
    {
        return DB::transaction(function () use ($user) {
            $row = User::whereKey($user->getKey())->lockForUpdate()->firstOrFail();
            $status = self::status($row);

            if ($status['phase'] === 'sudah') {
                throw new RewardException('ALREADY_CLAIMED', 'Hadiah hari ini sudah diklaim.');
            }

            $hari = $status['today_day'];
            $hadiah = collect(config('poin.hadiah_harian'))->firstWhere('hari', $hari);

            DailyCheckin::create([
                'user_id' => $row->getKey(),
                'claim_date' => now(config('poin.timezone'))->toDateString(),
                'cycle_day' => $hari,
                'points' => $hadiah['poin'],
            ]);

            self::tambah($row, $hadiah['poin'], PointTransaction::TYPE_DAILY_CHECKIN, "Klaim harian hari ke-{$hari}");

            // Hari bonus: tambahan voucher gratis ongkir bila kodenya diatur di config
            if (($hadiah['bonus'] ?? false) && ($kode = config('poin.voucher_bonus_hari_7'))) {
                $voucher = Voucher::berlaku()->where('code', strtoupper(trim($kode)))->first();

                if ($voucher) {
                    UserVoucher::create([
                        'user_id' => $row->getKey(),
                        'voucher_id' => $voucher->getKey(),
                        'points_spent' => 0,
                        'redeemed_at' => now(),
                    ]);
                }
            }

            return self::status($row->refresh());
        });
    }
}