<?php

namespace App\Http\Controllers\Api\Driver;

use App\Http\Controllers\Controller;
use App\Support\ApiV1;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SopController extends Controller
{
    public function index(): JsonResponse
    {
        return ApiV1::ok([
            [
                'id' => 'sop-1',
                'title' => 'Jaga Kesegaran & Kebersihan Barang',
                'points' => [
                    'Pastikan bahan pangan segar ditempatkan terpisah dari barang berbau tajam.',
                    'Gunakan tas atau wadah pengantaran yang bersih dan tertutup rapat.',
                ],
                'tone' => 'success',
            ],
            [
                'id' => 'sop-2',
                'title' => 'Verifikasi Pesanan Sebelum Berangkat',
                'points' => [
                    'Cocokkan jumlah dan jenis barang dengan daftar pesanan di aplikasi.',
                    'Wajib mengambil foto bukti pengambilan di toko sebelum mulai mengantar.',
                ],
                'tone' => 'info',
            ],
            [
                'id' => 'sop-3',
                'title' => 'Etika & Ketepatan Pengantaran',
                'points' => [
                    'Hubungi pembeli dengan sopan jika alamat sulit ditemukan atau ada catatan khusus.',
                    'Antarkan pesanan tepat waktu sesuai rute dan estimasi.',
                ],
                'tone' => 'warning',
            ],
            [
                'id' => 'sop-4',
                'title' => 'Bukti Serah Terima Wajib',
                'points' => [
                    'Ambil foto bukti serah terima barang di lokasi pembeli.',
                    'Dilarang membatalkan pesanan yang sudah berstatus sedang diantar.',
                ],
                'tone' => 'primary',
            ],
        ]);
    }

    public function acknowledge(Request $request): JsonResponse
    {
        $request->validate([
            'agreed' => ['required', 'accepted'],
        ]);

        $profile = $request->user()->driverProfile;

        if ($profile === null) {
            return ApiV1::error('NOT_REGISTERED', 'Profil driver tidak ditemukan.', 404);
        }

        $profile->update([
            'sop_acknowledged_at' => now(),
        ]);

        return ApiV1::ok([
            'sopAcknowledged' => true,
            'acknowledgedAt' => $profile->sop_acknowledged_at->utc()->toIso8601String(),
        ]);
    }
}
