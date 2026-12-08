<?php

namespace App\Services;

use App\Enums\CourierProvider;
use App\Enums\OrderStatus;
use App\Jobs\BookParcels;
use App\Models\CourierAccount;
use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Collection;

class BookingService
{
    /**
     * Queue courier booking for the given orders. Returns how many were queued
     * and which were skipped (already booked, or not ready to ship).
     *
     * @param  Collection<int, Order>  $orders
     * @return array{queued: int, skipped: list<string>}
     */
    public function queue(Collection $orders, CourierAccount $account, ?User $by): array
    {
        $ready = [OrderStatus::Confirmed, OrderStatus::Packed, OrderStatus::Hold];
        $skipped = [];
        $ids = [];

        foreach ($orders as $order) {
            if ($order->isBooked()) {
                $skipped[] = "{$order->number} is already booked";
            } elseif (! in_array($order->status, $ready, true)) {
                $skipped[] = "{$order->number} is {$order->status->label()}; confirm it first";
            } else {
                $ids[] = $order->id;
            }
        }

        if ($ids) {
            Order::whereIn('id', $ids)->update(['booking_state' => 'queued', 'booking_error' => null]);

            // Steadfast takes up to 500 parcels in one call. Pathao books one
            // parcel per call, so each gets its own job and workers run them in parallel.
            $batches = $account->provider === CourierProvider::Steadfast ? array_chunk($ids, 500) : array_chunk($ids, 1);
            foreach ($batches as $batch) {
                BookParcels::dispatch($account->tenant_id, $account->id, $batch, $by?->id);
            }
        }

        return ['queued' => count($ids), 'skipped' => $skipped];
    }
}
