<?php

namespace App\Jobs;

use App\Couriers\CourierStatusUpdater;
use App\Models\CourierAccount;
use App\Models\Order;
use App\Support\Tenancy\TenantContext;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ProcessCourierWebhook implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public int $courierAccountId, public ?string $consignmentId, public ?string $invoice, public string $status) {}

    public function handle(CourierStatusUpdater $updater, TenantContext $context): void
    {
        $account = CourierAccount::withoutGlobalScopes()->with('tenant')->find($this->courierAccountId);
        if (! $account) {
            return;
        }

        $context->run($account->tenant, function () use ($account, $updater) {
            $order = Order::where('courier_account_id', $account->id)
                ->where(function ($q) {
                    $q->when($this->consignmentId, fn ($q) => $q->where('consignment_id', $this->consignmentId))
                        ->when(! $this->consignmentId && $this->invoice, fn ($q) => $q->where('number', $this->invoice));
                })
                ->first();

            if ($order) {
                $updater->apply($order, $this->status);
            }
        });
    }
}
