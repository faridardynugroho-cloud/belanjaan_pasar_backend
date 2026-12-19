<?php

namespace App\Http\Controllers\Api\Driver;

use App\Enums\DeliveryOrderStatus;
use App\Http\Controllers\Controller;
use App\Models\DeliveryOrder;
use App\Services\FeeCalculator;
use App\Support\ApiV1;
use App\Support\MobileOrderFormatter;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class IncomeController extends Controller
{
    public function __construct(
        private readonly FeeCalculator $feeCalculator,
    ) {}

    public function summary(Request $request): JsonResponse
    {
        $profile = $request->user()->driverProfile;

        $completedToday = DeliveryOrder::query()
            ->with('order.market')
            ->whereHas('delivery', fn ($q) => $q->where('driver_profile_id', $profile->driver_profile_id))
            ->where('status', DeliveryOrderStatus::Completed->value)
            ->whereDate('completed_at', today())
            ->get();

        $shipping = $completedToday->sum(
            fn (DeliveryOrder $do) => MobileOrderFormatter::calculateDriverEarning($do, $this->feeCalculator),
        );
        $incentive = 0;

        return ApiV1::ok([
            'dateLabel' => 'Hari Ini, ' . now()->locale('id')->translatedFormat('l d M'),
            'total' => $shipping + $incentive,
            'shipping' => $shipping,
            'incentive' => $incentive,
        ]);
    }

    public function history(Request $request): JsonResponse
    {
        $period = $request->string('period', 'daily')->toString();
        if (! in_array($period, ['daily', 'weekly'], true)) {
            $period = 'daily';
        }

        $profile = $request->user()->driverProfile;

        $orders = DeliveryOrder::query()
            ->with('order.market')
            ->whereHas('delivery', fn ($q) => $q->where('driver_profile_id', $profile->driver_profile_id))
            ->where('status', DeliveryOrderStatus::Completed->value)
            ->whereNotNull('completed_at')
            ->orderByDesc('completed_at')
            ->get();

        $grouped = $orders->groupBy(function (DeliveryOrder $do) use ($period) {
            return $period === 'weekly'
                ? $do->completed_at->format('o-\\WW')
                : $do->completed_at->format('Y-m-d');
        });

        $data = $grouped->map(function ($group, string $key) use ($period) {
            /** @var Carbon $firstDate */
            $firstDate = $group->first()->completed_at;
            $shipping = $group->sum(
                fn (DeliveryOrder $do) => MobileOrderFormatter::calculateDriverEarning($do, $this->feeCalculator),
            );

            $dateLabel = $period === 'weekly'
                ? $firstDate->copy()->startOfWeek()->locale('id')->translatedFormat('d M')
                    . ' - '
                    . $firstDate->copy()->endOfWeek()->locale('id')->translatedFormat('d M Y')
                : $firstDate->locale('id')->translatedFormat('l, d M');

            return [
                'id' => "{$period}-{$key}",
                'dateLabel' => $dateLabel,
                'orderCount' => $group->count(),
                'amount' => $shipping,
                'shipping' => $shipping,
                'incentive' => 0,
            ];
        })->values()->all();

        return ApiV1::ok($data);
    }

    public function show(Request $request, string $id): JsonResponse
    {
        $profile = $request->user()->driverProfile;

        $query = DeliveryOrder::query()
            ->with('order.market')
            ->whereHas('delivery', fn ($q) => $q->where('driver_profile_id', $profile->driver_profile_id))
            ->where('status', DeliveryOrderStatus::Completed->value)
            ->whereNotNull('completed_at');

        if (str_starts_with($id, 'daily-')) {
            $date = substr($id, strlen('daily-'));
            $query->whereDate('completed_at', $date);
        } elseif (str_starts_with($id, 'weekly-')) {
            $weekPart = substr($id, strlen('weekly-'));
            if (preg_match('/^(\d{4})-W(\d{2})$/', $weekPart, $m) === 1) {
                $start = Carbon::now()->setISODate((int) $m[1], (int) $m[2])->startOfWeek();
                $end = $start->copy()->endOfWeek();
                $query->whereBetween('completed_at', [$start, $end]);
            }
        } else {
            return ApiV1::error('NOT_FOUND', 'Periode pendapatan tidak ditemukan.', 404);
        }

        $orders = $query->orderByDesc('completed_at')->get();
        if ($orders->isEmpty()) {
            return ApiV1::error('NOT_FOUND', 'Tidak ada data pendapatan pada periode tersebut.', 404);
        }

        $firstDate = $orders->first()->completed_at;
        $shipping = $orders->sum(
            fn (DeliveryOrder $do) => MobileOrderFormatter::calculateDriverEarning($do, $this->feeCalculator),
        );

        $dateLabel = str_starts_with($id, 'weekly-')
            ? $firstDate->copy()->startOfWeek()->locale('id')->translatedFormat('d M')
                . ' - '
                . $firstDate->copy()->endOfWeek()->locale('id')->translatedFormat('d M Y')
            : $firstDate->locale('id')->translatedFormat('l, d M');

        return ApiV1::ok([
            'summary' => [
                'id' => $id,
                'dateLabel' => $dateLabel,
                'orderCount' => $orders->count(),
                'amount' => $shipping,
                'shipping' => $shipping,
                'incentive' => 0,
            ],
            'orders' => $orders->map(function (DeliveryOrder $do) {
                $earning = MobileOrderFormatter::calculateDriverEarning($do, $this->feeCalculator);
                $code = $do->order?->order_number ?: (string) $do->order_id;

                return [
                    'id' => (string) $do->delivery_order_id,
                    'orderCode' => '#' . ltrim($code, '#'),
                    'customerName' => $do->order?->recipient_name ?? 'Pelanggan',
                    'total' => $earning,
                    'completedAt' => $do->completed_at?->timezone('Asia/Jakarta')->format('H:i') . ' WIB',
                ];
            })->values()->all(),
        ]);
    }

    public function orderHistory(Request $request): JsonResponse
    {
        $limit = max(1, min(100, (int) $request->integer('limit', 20)));
        $profile = $request->user()->driverProfile;

        $paginator = DeliveryOrder::query()
            ->with('order.market')
            ->whereHas('delivery', fn ($q) => $q->where('driver_profile_id', $profile->driver_profile_id))
            ->where('status', DeliveryOrderStatus::Completed->value)
            ->orderByDesc('completed_at')
            ->paginate($limit);

        $items = $paginator->getCollection()->map(function (DeliveryOrder $do) {
            $earning = MobileOrderFormatter::calculateDriverEarning($do, $this->feeCalculator);
            $code = $do->order?->order_number ?: (string) $do->order_id;

            return [
                'id' => (string) $do->delivery_order_id,
                'orderCode' => '#' . ltrim($code, '#'),
                'customerName' => $do->order?->recipient_name ?? 'Pelanggan',
                'total' => $earning,
                'completedAt' => $do->completed_at?->timezone('Asia/Jakarta')->format('d M Y, H:i') . ' WIB',
            ];
        })->values()->all();

        return ApiV1::ok($items);
    }
}
