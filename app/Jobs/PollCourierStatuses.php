<?php

namespace App\Jobs;

use App\Couriers\CourierManager;
use App\Couriers\CourierStatusUpdater;
use App\Enums\OrderStatus;
use App\Models\Order;
use App\Support\Tenancy\TenantContext;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Safety net for missed webhooks: re-checks parcels in transit that have
 * not had an update for a few hours. Scheduled in routes/console.php.
 */
class PollCourierStatuses implements ShouldQueue
{
    use Queueable;

    public function handle(CourierManager $couriers, CourierStatusUpdater $updater, TenantContext $context): void
    {
        Order::withoutGlobalScopes()
            ->with(['courierAccount' => fn ($q) => $q->withoutGlobalScopes(), 'tenant'])
            ->whereIn('status', [OrderStatus::Dispatched->value, OrderStatus::Hold->value])
            ->whereNotNull('consignment_id')
            ->where(fn ($q) => $q->whereNull('courier_updated_at')->orWhere('courier_updated_at', '<', now()->subHours(4)))
            ->limit(500)
            ->get()
            ->each(function (Order $order) use ($couriers, $updater, $context) {
                if (! $order->courierAccount) {
                    return;
                }
                $context->run($order->tenant, function () use ($order, $couriers, $updater) {
                    try {
                        $status = $couriers->driver($order->courierAccount)->fetchStatus($order);
                        $status ? $updater->apply($order, $status) : $order->forceFill(['courier_updated_at' => now()])->save();
                    } catch (Throwable $e) {
                        report($e);
                    }
                });
            });
    }
}
