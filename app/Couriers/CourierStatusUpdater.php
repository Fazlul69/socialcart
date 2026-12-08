<?php

namespace App\Couriers;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Services\OrderService;

/**
 * FR-3.4: applies a courier status (from a webhook or a poll) to an order.
 * Idempotent: the same status twice changes nothing.
 */
class CourierStatusUpdater
{
    public function __construct(private OrderService $orders, private CourierManager $couriers) {}

    public function apply(Order $order, string $courierStatus): void
    {
        $order->loadMissing('courierAccount');
        $order->forceFill(['courier_status' => $courierStatus, 'courier_updated_at' => now()])->save();

        if (! $order->courierAccount) {
            return;
        }

        $target = $this->couriers->driver($order->courierAccount)->mapStatus($courierStatus);
        if (! $target || $target === $order->status) {
            return;
        }

        // Couriers are the source of truth once a parcel is with them, so we
        // accept their final word even if the local pipeline skipped a step.
        $force = in_array($target, [OrderStatus::Delivered, OrderStatus::Returned], true);
        if ($force || $order->status->canMoveTo($target)) {
            $this->orders->transition($order, $target, null, 'Courier: '.$courierStatus, force: $force);
        }
    }
}
