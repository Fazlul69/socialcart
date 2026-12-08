<?php

namespace App\Services;

use App\Models\Order;
use App\Models\Tenant;

/**
 * FR-7.2 feature-gate hook. Every limit on the default free_unlimited plan is
 * null, so every check passes at launch. Paid tiers only need plan rows with
 * numbers in them; callers do not change.
 */
class PlanGate
{
    public const ORDERS = 'monthly_order_quota';

    public const PAGES = 'page_limit';

    public const SEATS = 'seat_limit';

    public const SMS = 'sms_credits';

    public function allows(Tenant $tenant, string $limit): bool
    {
        $max = $tenant->plan?->{$limit};
        if ($max === null) {
            return true;
        }

        return $this->usage($tenant, $limit) < $max;
    }

    public function usage(Tenant $tenant, string $limit): int
    {
        return match ($limit) {
            self::ORDERS => Order::withoutGlobalScopes()->where('tenant_id', $tenant->id)
                ->where('created_at', '>=', now()->startOfMonth())->count(),
            self::SEATS => $tenant->users()->count(),
            default => 0,
        };
    }

    public function hasFeature(Tenant $tenant, string $feature): bool
    {
        $features = $tenant->plan?->features;

        return $features === null || in_array($feature, $features, true) || in_array('*', $features, true);
    }
}
