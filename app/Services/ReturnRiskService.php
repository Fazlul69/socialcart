<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Models\Order;
use Illuminate\Support\Facades\DB;

/**
 * FR-4.1 delivery success / return-risk check by phone number.
 *
 * Counts are pooled across every shop on the platform, because a buyer who
 * refuses parcels usually does it to many sellers. Only counts leave this
 * service: never another shop's name, customer name or address.
 */
class ReturnRiskService
{
    public function check(string $phone, ?int $tenantId = null): array
    {
        $phone = PhoneNumber::normalize($phone);
        if (! $phone) {
            return ['phone' => null, 'level' => 'unknown', 'total' => 0, 'delivered' => 0, 'returned' => 0, 'success_rate' => null, 'shop_orders' => 0];
        }

        $rows = DB::table('orders')
            ->where('customer_phone', $phone)
            ->selectRaw('status, count(*) as c')
            ->groupBy('status')
            ->pluck('c', 'status');

        $delivered = (int) ($rows[OrderStatus::Delivered->value] ?? 0);
        $returned = (int) ($rows[OrderStatus::Returned->value] ?? 0);
        $settled = $delivered + $returned;
        $rate = $settled > 0 ? round($delivered / $settled * 100) : null;

        $level = match (true) {
            $settled === 0 => 'new',
            $returned >= 2 && $rate < 70, $rate !== null && $rate < 50 => 'high',
            $returned >= 1 && $rate < 85 => 'medium',
            default => 'low',
        };

        return [
            'phone' => $phone,
            'level' => $level,
            'total' => (int) $rows->sum(),
            'delivered' => $delivered,
            'returned' => $returned,
            'success_rate' => $rate,
            'shop_orders' => $tenantId
                ? Order::withoutGlobalScopes()->where('tenant_id', $tenantId)->where('customer_phone', $phone)->count()
                : 0,
        ];
    }
}
