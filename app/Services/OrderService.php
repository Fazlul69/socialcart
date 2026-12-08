<?php

namespace App\Services;

use App\Enums\DeliveryZone;
use App\Enums\OrderStatus;
use App\Exceptions\InvalidTransitionException;
use App\Models\Order;
use App\Models\ProductVariant;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class OrderService
{
    public function __construct(private StockService $stock) {}

    /**
     * @param  array{customer_name: string, customer_phone: string, customer_address: string, delivery_zone?: string,
     *     delivery_fee?: float|null, discount?: float, advance_paid?: float, payment_method?: string, payment_reference?: ?string,
     *     notes?: ?string, source?: string, items: list<array{variant_id: int, quantity: int, unit_price?: float|null}>}  $data
     */
    public function create(Tenant $tenant, array $data, ?User $by = null): Order
    {
        return DB::transaction(function () use ($tenant, $data, $by) {
            $zone = $data['delivery_zone'] ?? DeliveryZone::InsideCity->value;

            $order = new Order([
                'number' => $tenant->nextOrderNumber(),
                'public_token' => Str::random(32),
                'status' => OrderStatus::New,
                'source' => $data['source'] ?? 'manual',
                'customer_name' => $data['customer_name'],
                'customer_phone' => PhoneNumber::normalize($data['customer_phone']) ?? $data['customer_phone'],
                'customer_address' => $data['customer_address'],
                'delivery_zone' => $zone,
                'delivery_fee' => $data['delivery_fee'] ?? $tenant->deliveryFee($zone),
                'discount' => $data['discount'] ?? 0,
                'advance_paid' => $data['advance_paid'] ?? 0,
                'payment_method' => $data['payment_method'] ?? 'cod',
                'payment_reference' => $data['payment_reference'] ?? null,
                'notes' => $data['notes'] ?? null,
                'created_by' => $by?->id,
            ]);
            $order->tenant_id = $tenant->id;
            $order->save();

            $this->syncItems($order, $data['items']);
            $order->recalculateTotals();
            $order->save();

            $order->statusLogs()->create(['to' => OrderStatus::New->value, 'user_id' => $by?->id, 'note' => 'Order created ('.$order->source.')']);

            return $order;
        });
    }

    public function update(Order $order, array $data): Order
    {
        return DB::transaction(function () use ($order, $data) {
            $order->fill(collect($data)->only([
                'customer_name', 'customer_address', 'delivery_zone', 'delivery_fee', 'discount',
                'advance_paid', 'payment_method', 'payment_reference', 'notes',
            ])->all());
            if (isset($data['customer_phone'])) {
                $order->customer_phone = PhoneNumber::normalize($data['customer_phone']) ?? $data['customer_phone'];
            }

            // Items can only change before stock is committed.
            if (isset($data['items']) && ! $order->stock_deducted) {
                $order->items()->delete();
                $this->syncItems($order, $data['items']);
            }

            $order->load('items');
            $order->recalculateTotals();
            $order->save();

            return $order;
        });
    }

    public function transition(Order $order, OrderStatus $to, ?User $by = null, ?string $note = null, bool $force = false): Order
    {
        $from = $order->status;
        if ($from === $to) {
            return $order;
        }
        if (! $force && ! $from->canMoveTo($to)) {
            throw new InvalidTransitionException($from, $to);
        }

        return DB::transaction(function () use ($order, $from, $to, $by, $note) {
            $order->loadMissing('items');

            if ($to->holdsStock()) {
                $this->stock->deduct($order);
            } elseif (in_array($to, [OrderStatus::Cancelled, OrderStatus::Returned, OrderStatus::New], true)) {
                $this->stock->restore($order);
            }

            $order->status = $to;
            match ($to) {
                OrderStatus::Confirmed => $order->confirmed_at ??= now(),
                OrderStatus::Dispatched => $order->dispatched_at ??= now(),
                OrderStatus::Delivered => $order->delivered_at ??= now(),
                default => null,
            };
            $order->save();

            $order->statusLogs()->create(['from' => $from->value, 'to' => $to->value, 'user_id' => $by?->id, 'note' => $note]);

            return $order;
        });
    }

    private function syncItems(Order $order, array $items): void
    {
        $variants = ProductVariant::with('product')
            ->where('tenant_id', $order->tenant_id)
            ->whereIn('id', collect($items)->pluck('variant_id'))
            ->get()->keyBy('id');

        foreach ($items as $line) {
            $variant = $variants->get($line['variant_id']);
            if (! $variant) {
                continue;
            }
            $order->items()->create([
                'product_variant_id' => $variant->id,
                'name' => $variant->displayName(),
                'quantity' => max(1, (int) $line['quantity']),
                'unit_price' => $line['unit_price'] ?? $variant->effectivePrice(),
                'unit_cost' => $variant->effectiveCost(),
            ]);
        }
        $order->load('items');
    }
}
