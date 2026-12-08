<?php

namespace App\Couriers;

use App\Enums\OrderStatus;
use App\Models\Order;
use Illuminate\Http\Request;

interface CourierDriver
{
    /**
     * Book parcels. Returns one ParcelResult per order, keyed by order id.
     *
     * @param  iterable<Order>  $orders
     * @return array<int, ParcelResult>
     */
    public function book(iterable $orders): array;

    /** Current raw courier status for a consignment, or null if unknown. */
    public function fetchStatus(Order $order): ?string;

    /** Map a raw courier status to our order status (null = no change). */
    public function mapStatus(string $courierStatus): ?OrderStatus;

    /** Check that a webhook request really came from this courier account. */
    public function verifyWebhook(Request $request, string $secret): bool;

    /** @return array{consignment_id: ?string, invoice: ?string, status: ?string} */
    public function parseWebhook(Request $request): array;
}
