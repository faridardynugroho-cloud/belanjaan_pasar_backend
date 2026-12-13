<?php

namespace App\Http\Controllers\Api\Customer;

use App\Http\Controllers\Controller;
use App\Services\PoinService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PoinController extends Controller
{
    /** Saldo, hari klaim, fase jam klaim, hitung mundur, dan daftar hadiah 7 hari. */
    public function show(Request $request): JsonResponse
    {
        return response()->json(['data' => PoinService::status($request->user())]);
    }

    public function claim(Request $request): JsonResponse
    {
        return response()->json(['data' => PoinService::klaimHarian($request->user())]);
    }

    public function history(Request $request): JsonResponse
    {
        return response()->json(
            $request->user()->pointTransactions()->latest('point_transaction_id')->paginate(20),
        );
    }
}