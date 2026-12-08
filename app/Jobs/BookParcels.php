<?php

namespace App\Jobs;

use App\Couriers\CourierManager;
use App\Enums\OrderStatus;
use App\Models\CourierAccount;
use App\Models\Order;
use App\Models\Tenant;
use App\Models\User;
use App\Services\OrderService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * FR-3.2 one-click / bulk courier booking, run on the queue (NFR: 50 parcels < 10s).
 * Not retried automatically: a retry after a timeout could create duplicate
 * consignments. Failed orders are marked so staff can re-book them.
 */
class BookParcels implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 120;

    /** @param list<int> $orderIds */
    public function __construct(
        public int $tenantId,
        public int $courierAccountId,
        public array $orderIds,
        public ?int $userId = null,
    ) {}

    public function handle(CourierManager $couriers, OrderService $orderService, TenantContext $context): void
    {
        $tenant = Tenant::findOrFail($this->tenantId);

        $context->run($tenant, function () use ($couriers, $orderService) {
            $account = CourierAccount::findOrFail($this->courierAccountId);
            $user = $this->userId ? User::find($this->userId) : null;

            $orders = Order::with('items')
                ->whereIn('id', $this->orderIds)
                ->whereNull('consignment_id')
                ->get();
            if ($orders->isEmpty()) {
                return;
            }

            $results = $couriers->driver($account)->book($orders);

            foreach ($orders as $order) {
                $result = $results[$order->id] ?? null;
                if (! $result?->ok) {
                    $order->forceFill(['booking_state' => 'failed', 'booking_error' => mb_substr($result?->error ?? 'Unknown error', 0, 250)])->save();

                    continue;
                }

                $order->forceFill([
                    'courier_account_id' => $account->id,
                    'courier_provider' => $account->provider->value,
                    'consignment_id' => $result->consignmentId,
                    'tracking_code' => $result->trackingCode,
                    'courier_status' => $result->status,
                    'booking_state' => 'booked',
                    'booking_error' => null,
                    'courier_updated_at' => now(),
                ])->save();

                try {
                    $orderService->transition($order, OrderStatus::Dispatched, $user, 'Booked with '.$account->provider->label().' #'.$result->consignmentId, force: true);
                } catch (Throwable $e) {
                    $order->forceFill(['booking_error' => mb_substr('Booked, but '.$e->getMessage(), 0, 250)])->save();
                }
            }
        });
    }

    public function failed(?Throwable $e): void
    {
        Order::withoutGlobalScopes()
            ->whereIn('id', $this->orderIds)
            ->whereNull('consignment_id')
            ->update(['booking_state' => 'failed', 'booking_error' => mb_substr($e?->getMessage() ?? 'Booking job failed', 0, 250)]);
    }
}
