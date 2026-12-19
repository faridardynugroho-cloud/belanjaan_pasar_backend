<?php

namespace App\Http\Controllers\Api\Driver;

use App\Enums\DeliveryOrderStatus;
use App\Exceptions\DeliveryRuleException;
use App\Http\Controllers\Controller;
use App\Models\Delivery;
use App\Models\DeliveryOrder;
use App\Models\DriverProfile;
use App\Models\DriverWallet;
use App\Models\DriverWalletTransaction;
use App\Services\DeliveryService;
use App\Services\FeeCalculator;
use App\Support\ApiV1;
use App\Support\MobileOrderFormatter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class OrderBatchController extends Controller
{
    private const DAILY_ORDER_TARGET = 10;

    public function __construct(
        private readonly DeliveryService $deliveryService,
        private readonly FeeCalculator $feeCalculator,
    ) {}

    public function active(Request $request): JsonResponse
    {
        $profile = $request->user()->driverProfile;

        $delivery = Delivery::query()
            ->where('driver_profile_id', $profile->driver_profile_id)
            ->active()
            ->with(['deliveryOrders.order.market', 'deliveryOrders.order.items.marketProduct.product'])
            ->latest('delivery_id')
            ->first();

        if ($delivery === null) {
            return ApiV1::ok(null);
        }

        return ApiV1::ok(MobileOrderFormatter::formatBatch($delivery, $this->feeCalculator));
    }

    public function accept(Request $request, string $batchId): JsonResponse
    {
        $validated = $request->validate([
            'orderIds' => ['nullable', 'array'],
            'orderIds.*' => ['string'],
        ]);

        $profile = $request->user()->driverProfile;
        $delivery = $this->resolveDriverDelivery($profile, $batchId);

        if ($delivery === null) {
            return ApiV1::error('ORDER_ALREADY_TAKEN', 'Batch pesanan tidak ditemukan atau sudah tidak aktif.', 409);
        }

        $pendingOrders = $delivery->deliveryOrders()
            ->with('order')
            ->where('status', DeliveryOrderStatus::Pending->value)
            ->get();

        if (! empty($validated['orderIds'])) {
            $requestedIds = $validated['orderIds'];
            $pendingOrders = $pendingOrders->filter(function (DeliveryOrder $do) use ($requestedIds) {
                $orderNum = $do->order?->order_number;

                return in_array($orderNum, $requestedIds, true)
                    || in_array((string) $do->order_id, $requestedIds, true)
                    || in_array((string) $do->delivery_order_id, $requestedIds, true);
            });
        }

        if ($pendingOrders->isEmpty()) {
            return ApiV1::error('ORDER_ALREADY_TAKEN', 'Pesanan sudah kedaluwarsa atau diambil driver lain.', 409);
        }

        foreach ($pendingOrders as $do) {
            $this->deliveryService->accept($profile, $do);
        }

        $batch = MobileOrderFormatter::formatBatch($delivery->fresh(), $this->feeCalculator);
        $batch['status'] = 'accepted';

        return ApiV1::ok($batch);
    }

    public function reject(Request $request, string $batchId): JsonResponse
    {
        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $profile = $request->user()->driverProfile;
        $delivery = $this->resolveDriverDelivery($profile, $batchId);

        if ($delivery === null) {
            return ApiV1::error('NOT_FOUND', 'Batch pesanan tidak ditemukan.', 404);
        }

        $reason = $validated['reason'] ?? 'rejected';
        $pendingOrders = $delivery->deliveryOrders()
            ->where('status', DeliveryOrderStatus::Pending->value)
            ->get();

        foreach ($pendingOrders as $do) {
            $this->deliveryService->reject($profile, $do, $reason);
        }

        return ApiV1::ok(null);
    }

    public function pickupProof(Request $request, string $orderId): JsonResponse
    {
        $validated = $request->validate([
            'proofUrl' => ['required', 'string'],
            'takenAt' => ['nullable', 'string'],
        ]);

        $profile = $request->user()->driverProfile;
        $deliveryOrder = $this->resolveDriverOrder($profile, $orderId);

        if ($deliveryOrder === null) {
            return ApiV1::error('NOT_FOUND', 'Pesanan tidak ditemukan.', 404);
        }

        if (! in_array($deliveryOrder->status, [
            DeliveryOrderStatus::Accepted->value,
            DeliveryOrderStatus::OnTheWay->value,
        ], true)) {
            throw new DeliveryRuleException(
                DeliveryRuleException::CODE_INVALID_STATUS,
                'Pesanan harus berstatus diterima sebelum mengunggah bukti pengambilan.',
            );
        }

        $deliveryOrder->update([
            'pickup_proof_photo' => ApiV1::extractStoragePath($validated['proofUrl']),
            'picked_up_at' => now(),
        ]);

        return ApiV1::ok([
            'orderId' => $deliveryOrder->order?->order_number ?: (string) $deliveryOrder->order_id,
            'status' => 'picked_up',
        ]);
    }

    public function delivering(Request $request, string $batchId): JsonResponse
    {
        $profile = $request->user()->driverProfile;
        $delivery = $this->resolveDriverDelivery($profile, $batchId);

        if ($delivery === null) {
            return ApiV1::error('NOT_FOUND', 'Batch pesanan tidak ditemukan.', 404);
        }

        $this->deliveryService->start($profile, $delivery);

        return ApiV1::ok([
            'status' => 'delivering',
        ]);
    }

    public function complete(Request $request, string $orderId): JsonResponse
    {
        $validated = $request->validate([
            'handoverProofUrl' => ['required', 'string'],
            'sopConfirmed' => ['required', 'accepted'],
            'completedAt' => ['nullable', 'string'],
        ]);

        $profile = $request->user()->driverProfile;
        $deliveryOrder = $this->resolveDriverOrder($profile, $orderId);

        if ($deliveryOrder === null) {
            return ApiV1::error('NOT_FOUND', 'Pesanan tidak ditemukan.', 404);
        }

        $completed = DB::transaction(function () use ($profile, $deliveryOrder, $validated) {
            $completedOrder = $this->deliveryService->complete($profile, $deliveryOrder, [
                'proof_photo' => ApiV1::extractStoragePath($validated['handoverProofUrl']),
            ]);

            $completedOrder->update(['sop_confirmed' => true]);

            $commission = MobileOrderFormatter::calculateDriverEarning($completedOrder, $this->feeCalculator);

            $wallet = DriverWallet::query()->firstOrCreate(
                ['driver_profile_id' => $profile->driver_profile_id],
                [
                    'balance' => 0,
                    'owner_name' => $profile->user?->name,
                ],
            );

            $lockedWallet = DriverWallet::query()
                ->whereKey($wallet->driver_wallet_id)
                ->lockForUpdate()
                ->firstOrFail();

            $lockedWallet->increment('balance', $commission);

            $orderCode = $completedOrder->order?->order_number ?: (string) $completedOrder->order_id;
            DriverWalletTransaction::query()->create([
                'driver_wallet_id' => $lockedWallet->driver_wallet_id,
                'tx_id' => 'PAY-' . now()->format('Ymd') . '-' . Str::upper(Str::random(6)),
                'title' => 'Ongkir Pesanan #' . $orderCode,
                'amount' => $commission,
                'kind' => 'payment',
                'status' => 'success',
                'paid_at' => now(),
            ]);

            return [
                'orderId' => $orderCode,
                'commissionEarned' => $commission,
                'walletBalance' => (int) $lockedWallet->fresh()->balance,
            ];
        });

        $completedToday = DeliveryOrder::query()
            ->whereHas('delivery', fn ($q) => $q->where('driver_profile_id', $profile->driver_profile_id))
            ->where('status', DeliveryOrderStatus::Completed->value)
            ->whereDate('completed_at', today())
            ->count();

        return ApiV1::ok([
            'orderId' => $completed['orderId'],
            'status' => 'completed',
            'commissionEarned' => $completed['commissionEarned'],
            'walletBalance' => $completed['walletBalance'],
            'dailyProgress' => [
                'completedToday' => $completedToday,
                'dailyTarget' => self::DAILY_ORDER_TARGET,
            ],
        ]);
    }

    private function resolveDriverDelivery(DriverProfile $profile, string $batchId): ?Delivery
    {
        return Delivery::query()
            ->where('driver_profile_id', $profile->driver_profile_id)
            ->where(function ($q) use ($batchId) {
                $q->where('delivery_number', $batchId);
                if (ctype_digit($batchId)) {
                    $q->orWhere('delivery_id', (int) $batchId);
                }
            })
            ->first();
    }

    private function resolveDriverOrder(DriverProfile $profile, string $orderId): ?DeliveryOrder
    {
        return DeliveryOrder::query()
            ->with('order.market')
            ->whereHas('delivery', fn ($q) => $q->where('driver_profile_id', $profile->driver_profile_id))
            ->where(function ($q) use ($orderId) {
                $q->whereHas('order', fn ($oq) => $oq->where('order_number', $orderId));
                if (ctype_digit($orderId)) {
                    $q->orWhere('order_id', (int) $orderId)
                        ->orWhere('delivery_order_id', (int) $orderId);
                }
            })
            ->latest('delivery_order_id')
            ->first();
    }
}
