<?php

namespace App\Http\Controllers\Api\Driver;

use App\Http\Controllers\Controller;
use App\Models\DriverProfile;
use App\Models\DriverWallet;
use App\Models\DriverWalletTransaction;
use App\Support\ApiV1;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class WalletController extends Controller
{
    private const MIN_TOPUP = 10000;

    private const MIN_TRANSFER = 10000;

    private const ALLOWED_BANKS = ['bca', 'bri', 'mandiri', 'bni'];

    public function show(Request $request): JsonResponse
    {
        $profile = $request->user()->driverProfile;
        $wallet = $this->getOrCreateWallet($profile);

        return ApiV1::ok([
            'balance' => (int) $wallet->balance,
            'mainAccount' => $wallet->main_account ?? '-',
            'ownerName' => $wallet->owner_name ?? $profile->user?->name ?? '',
        ]);
    }

    public function transactions(Request $request): JsonResponse
    {
        $filter = $request->string('filter', 'all')->toString();
        $profile = $request->user()->driverProfile;
        $wallet = $this->getOrCreateWallet($profile);

        $query = $wallet->transactions()
            ->whereIn('status', ['success', 'paid'])
            ->orderByDesc('driver_wallet_transaction_id');

        if ($filter === 'in') {
            $query->where('amount', '>', 0);
        } elseif ($filter === 'out') {
            $query->where('amount', '<', 0);
        }

        $items = $query->get()->map(fn (DriverWalletTransaction $tx) => [
            'id' => $tx->tx_id,
            'title' => $tx->title,
            'createdAt' => $tx->created_at->getTimestampMs(),
            'amount' => (int) $tx->amount,
            'kind' => $tx->kind,
            'status' => $tx->status === 'paid' ? 'success' : $tx->status,
        ])->values()->all();

        return ApiV1::ok($items);
    }

    public function topup(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'amount' => ['required', 'integer', 'min:' . self::MIN_TOPUP],
            'method' => ['required', 'in:bca,qris'],
        ]);

        $profile = $request->user()->driverProfile;
        $wallet = $this->getOrCreateWallet($profile);

        $method = $validated['method'];
        $txId = 'TOP-' . strtoupper($method) . '-' . now()->format('Ymd') . '-' . strtoupper(Str::random(4));
        $expiresAt = now()->addDay();

        $vaNumber = $method === 'bca'
            ? '82710' . str_pad((string) $profile->driver_profile_id, 4, '0', STR_PAD_LEFT) . random_int(100000, 999999)
            : null;
        $qrisString = $method === 'qris'
            ? '00020101021226580014ID.BELANJAAN.QRIS0118936000010000000000' . $txId
            : null;

        $tx = DriverWalletTransaction::query()->create([
            'driver_wallet_id' => $wallet->driver_wallet_id,
            'tx_id' => $txId,
            'title' => 'Isi Saldo (' . strtoupper($method) . ')',
            'amount' => (int) $validated['amount'],
            'kind' => 'topup',
            'status' => 'pending',
            'method' => $method,
            'va_number' => $vaNumber,
            'qris_string' => $qrisString,
            'expires_at' => $expiresAt,
        ]);

        return ApiV1::ok([
            'txId' => $tx->tx_id,
            'amount' => (int) $tx->amount,
            'method' => $tx->method,
            'vaNumber' => $tx->va_number,
            'qrisString' => $tx->qris_string,
            'expiresAt' => $tx->expires_at->utc()->toIso8601String(),
        ], 'OK', 201);
    }

    public function topupStatus(Request $request, string $txId): JsonResponse
    {
        $profile = $request->user()->driverProfile;
        $wallet = $this->getOrCreateWallet($profile);

        $tx = DriverWalletTransaction::query()
            ->where('driver_wallet_id', $wallet->driver_wallet_id)
            ->where('tx_id', $txId)
            ->where('kind', 'topup')
            ->first();

        if ($tx === null) {
            return ApiV1::error('NOT_FOUND', 'Transaksi top up tidak ditemukan.', 404);
        }

        $result = DB::transaction(function () use ($tx, $wallet) {
            $lockedTx = DriverWalletTransaction::query()
                ->whereKey($tx->driver_wallet_transaction_id)
                ->lockForUpdate()
                ->firstOrFail();

            $lockedWallet = DriverWallet::query()
                ->whereKey($wallet->driver_wallet_id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedTx->status === 'pending') {
                $lockedTx->update([
                    'status' => 'paid',
                    'paid_at' => now(),
                ]);
                $lockedWallet->increment('balance', (int) $lockedTx->amount);
            }

            return [
                'txId' => $lockedTx->tx_id,
                'status' => $lockedTx->status,
                'paidAt' => $lockedTx->paid_at?->utc()->toIso8601String(),
                'newBalance' => (int) $lockedWallet->fresh()->balance,
            ];
        });

        return ApiV1::ok($result);
    }

    public function bankLookup(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'bankId' => ['required', 'string', 'in:' . implode(',', self::ALLOWED_BANKS)],
            'accountNumber' => ['required', 'string', 'digits_between:10,16'],
        ]);

        $user = $request->user();
        $profile = $user->driverProfile;

        if ($profile?->bank_account === $validated['accountNumber']) {
            return ApiV1::ok([
                'ownerName' => strtoupper($user->name),
            ]);
        }

        return ApiV1::ok([
            'ownerName' => strtoupper($user->name),
        ]);
    }

    public function transfer(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'idempotencyKey' => ['required', 'string', 'max:64'],
            'bankId' => ['required', 'string', 'in:' . implode(',', self::ALLOWED_BANKS)],
            'accountNumber' => ['required', 'string', 'digits_between:10,16'],
            'ownerName' => ['required', 'string', 'max:255'],
            'amount' => ['required', 'integer'],
            'note' => ['nullable', 'string', 'max:255'],
            'pin' => ['required', 'string', 'digits:4'],
        ]);

        if ((int) $validated['amount'] < self::MIN_TRANSFER) {
            return ApiV1::error('BELOW_MINIMUM_TRANSFER', 'Nominal transfer minimal Rp 10.000.', 400);
        }

        $user = $request->user();
        $pinValid = ($user->transfer_pin !== null && Hash::check($validated['pin'], $user->transfer_pin));

        if (! $pinValid) {
            return ApiV1::error('INVALID_PIN', 'PIN transfer tidak valid.', 401);
        }

        $profile = $user->driverProfile;
        $wallet = $this->getOrCreateWallet($profile);

        $existing = DriverWalletTransaction::query()
            ->where('idempotency_key', $validated['idempotencyKey'])
            ->first();

        if ($existing !== null) {
            return ApiV1::ok([
                'txId' => $existing->tx_id,
                'status' => $existing->status,
                'amount' => abs((int) $existing->amount),
                'newBalance' => (int) $wallet->fresh()->balance,
                'createdAt' => $existing->created_at->utc()->toIso8601String(),
            ]);
        }

        $amount = (int) $validated['amount'];

        $result = DB::transaction(function () use ($wallet, $validated, $amount) {
            $lockedWallet = DriverWallet::query()
                ->whereKey($wallet->driver_wallet_id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedWallet->balance < $amount) {
                return null;
            }

            $lockedWallet->decrement('balance', $amount);

            $tx = DriverWalletTransaction::query()->create([
                'driver_wallet_id' => $lockedWallet->driver_wallet_id,
                'tx_id' => $validated['idempotencyKey'],
                'idempotency_key' => $validated['idempotencyKey'],
                'title' => 'Transfer ke ' . strtoupper($validated['bankId']) . ' • ' . $validated['ownerName'],
                'amount' => -$amount,
                'kind' => 'transfer',
                'status' => 'success',
                'bank_id' => $validated['bankId'],
                'account_number' => $validated['accountNumber'],
                'owner_name' => $validated['ownerName'],
                'note' => $validated['note'] ?? null,
                'paid_at' => now(),
            ]);

            return [
                'txId' => $tx->tx_id,
                'status' => $tx->status,
                'amount' => $amount,
                'newBalance' => (int) $lockedWallet->fresh()->balance,
                'createdAt' => $tx->created_at->utc()->toIso8601String(),
            ];
        });

        if ($result === null) {
            return ApiV1::error('INSUFFICIENT_BALANCE', 'Saldo dompet tidak mencukupi.', 400);
        }

        return ApiV1::ok($result);
    }

    private function getOrCreateWallet(DriverProfile $profile): DriverWallet
    {
        return DriverWallet::query()->firstOrCreate(
            ['driver_profile_id' => $profile->driver_profile_id],
            [
                'balance' => 0,
                'main_account' => $profile->bank_account
                    ? (($profile->bank_name ?? 'BCA') . ' •••• ' . substr($profile->bank_account, -4) . ' (' . $profile->user?->name . ')')
                    : null,
                'owner_name' => $profile->user?->name,
            ],
        );
    }
}
