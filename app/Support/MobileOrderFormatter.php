<?php

namespace App\Support;

use App\Enums\DeliveryOrderStatus;
use App\Models\Delivery;
use App\Models\DeliveryOrder;
use App\Services\FeeCalculator;

class MobileOrderFormatter
{
    public const RESPONSE_WINDOW_SECONDS = 10;

    /**
     * @return array<string, mixed>
     */
    public static function formatBatch(Delivery $delivery, FeeCalculator $feeCalculator): array
    {
        $delivery->loadMissing([
            'deliveryOrders' => fn($q) => $q->where('status', '!=', DeliveryOrderStatus::Rejected->value)->orderBy('delivery_order_id'),
            'deliveryOrders.order.market',
            'deliveryOrders.order.items.marketProduct.product',
        ]);

        $orders = [];
        $proofs = [];
        $completedIds = [];

        foreach ($delivery->deliveryOrders as $index => $deliveryOrder) {
            $order = $deliveryOrder->order;
            if ($order === null) {
                continue;
            }

            $orderId = $order->order_number ?: (string) $order->order_id;
            $formatted = self::formatOrder($deliveryOrder, $index + 1, $feeCalculator);
            $orders[] = $formatted;

            if ($deliveryOrder->pickup_proof_photo !== null) {
                $proofs[$orderId] = ApiV1::toPublicUrl($deliveryOrder->pickup_proof_photo);
            }

            if ($deliveryOrder->status === DeliveryOrderStatus::Completed->value) {
                $completedIds[] = $orderId;
            }
        }

        return [
            'batchId' => $delivery->delivery_number ?: (string) $delivery->delivery_id,
            'deliveryId' => $delivery->delivery_id,
            'status' => $delivery->status(),
            'responseWindowSeconds' => self::RESPONSE_WINDOW_SECONDS,
            'orders' => $orders,
            'proofs' => $proofs,
            'completedIds' => $completedIds,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function formatOrder(DeliveryOrder $deliveryOrder, int $sequence, FeeCalculator $feeCalculator): array
    {
        $order = $deliveryOrder->order;
        $market = $order->market;
        $distanceKm = 0.0;

        if ($market !== null && $market->latitude !== null && $market->longitude !== null) {
            $distanceKm = round($feeCalculator->distanceKmBetween(
                (float) $market->latitude,
                (float) $market->longitude,
                (float) $order->shipping_latitude,
                (float) $order->shipping_longitude,
            ), 2);
        }

        $earning = self::calculateDriverEarning($deliveryOrder, $feeCalculator, $distanceKm);

        $items = $order->items->map(function ($item) {
            $name = $item->product_name ?? $item->marketProduct?->product?->name ?? 'Produk';
            $qty = (float) ($item->quantity ?? 1);

            return [
                'name' => "{$qty}x {$name}",
                'price' => (int) round((float) ($item->subtotal ?? $item->unit_price ?? 0)),
            ];
        })->values()->all();

        return [
            'id' => $order->order_number ?: (string) $order->order_id,
            'deliveryOrderId' => $deliveryOrder->delivery_order_id,
            'orderId' => $order->order_id,
            'sequence' => $sequence,
            'status' => $deliveryOrder->status,
            'fare' => $earning,
            'distanceKm' => $distanceKm,
            'bonus' => 0,
            'responseWindowSeconds' => self::RESPONSE_WINDOW_SECONDS,
            'pickup' => [
                'name' => $market?->name ?? 'Pasar',
                'address' => $market?->address ?? '',
                'coordinate' => [
                    'latitude' => (float) ($market?->latitude ?? 0),
                    'longitude' => (float) ($market?->longitude ?? 0),
                ],
            ],
            'dropoff' => [
                'name' => $order->recipient_name,
                'address' => $order->shipping_address,
                'coordinate' => [
                    'latitude' => (float) $order->shipping_latitude,
                    'longitude' => (float) $order->shipping_longitude,
                ],
            ],
            'detail' => [
                'code' => '#' . ($order->order_number ?: $order->order_id),
                'buyerName' => $order->recipient_name,
                'buyerPhone' => $order->recipient_phone,
                'buyerNote' => $deliveryOrder->received_note ?? '',
                'pickupName' => $market?->name ?? 'Pasar',
                'pickupAddress' => $market?->address ?? '',
                'dropoffAddress' => $order->shipping_address,
                'items' => $items,
            ],
        ];
    }

    public static function calculateDriverEarning(
        DeliveryOrder $deliveryOrder,
        FeeCalculator $feeCalculator,
        ?float $distanceKm = null,
    ): int {
        $order = $deliveryOrder->order;
        if ($order === null) {
            return 0;
        }

        $market = $order->market;
        if ($distanceKm === null && $market !== null && $market->latitude !== null && $market->longitude !== null) {
            $distanceKm = $feeCalculator->distanceKmBetween(
                (float) $market->latitude,
                (float) $market->longitude,
                (float) $order->shipping_latitude,
                (float) $order->shipping_longitude,
            );
        }

        $maxDistance = (float) config('delivery.max_distance_km', 7);
        if ($distanceKm !== null && $distanceKm <= $maxDistance) {
            $calc = $feeCalculator->calculate($distanceKm, (int) $order->total_weight_grams);

            return $calc['driver_earning'];
        }

        $fee = (int) round((float) $order->delivery_fee);
        $appFee = (int) config('delivery.base_app_fee', 1000);

        return max(0, $fee - $appFee);
    }
}
