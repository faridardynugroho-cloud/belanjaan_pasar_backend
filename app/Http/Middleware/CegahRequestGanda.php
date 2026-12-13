<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

class CegahRequestGanda
{
    /**
     * Tolak request identik (user + metode + path + isi) yang masuk
     * lagi dalam $detik detik. Hanya untuk metode yang mengubah data.
     */
    public function handle(Request $request, Closure $next, int $detik = 3): Response
    {
        // GET/HEAD/OPTIONS tidak mengubah data, lewati.
        if ($request->isMethodSafe()) {
            return $next($request);
        }

        $kunci = $this->buatKunci($request);

        // add() hanya berhasil kalau kunci belum ada (atomik).
        if (! Cache::add($kunci, true, $detik)) {
            return response()->json([
                'error_code' => 'DUPLICATE_REQUEST',
                'message' => 'Permintaan yang sama sedang atau baru saja diproses. Tunggu sebentar.',
            ], 409);
        }

        $response = $next($request);

        // Kalau gagal (validasi/server error), lepas kunci supaya bisa dicoba lagi.
        if ($response->getStatusCode() >= 400) {
            Cache::forget($kunci);
        }

        return $response;
    }

    private function buatKunci(Request $request): string
    {
        // Sudah login -> pakai user ID, belum login -> pakai IP.
        $pemilik = $request->user()?->getAuthIdentifier() ?? $request->ip();

        // Isi request tanpa file, ditambah nama + ukuran file (untuk upload dokumen).
        $isi = json_encode($request->except(array_keys($request->allFiles())));
        $file = collect(Arr::flatten($request->allFiles()))
            ->map(fn ($f) => $f->getClientOriginalName().':'.$f->getSize())
            ->implode('|');

        return 'cegah-ganda:'.sha1(implode('|', [
            $pemilik,
            $request->method(),
            $request->path(),
            $isi,
            $file,
        ]));
    }
}