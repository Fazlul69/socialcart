<?php

namespace App\Services;

use App\Exceptions\InsufficientStockException;
use App\Models\Order;
use App\Models\ProductVariant;
use Illuminate\Support\Facades\DB;

/**
 * FR-6.1: stock is deducted when an order is confirmed and restored when it
 * is cancelled or returned. Rows are locked so two moderators confirming at
 * the same time cannot oversell the last unit.
 */
class StockService
{
    public function deduct(Order $order): void
    {
        if ($order->stock_deducted) {
            return;
        }

        DB::transaction(function () use ($order) {
            foreach ($order->items as $item) {
                if (! $item->product_variant_id) {
                    continue;
                }
                $variant = ProductVariant::whereKey($item->product_variant_id)->lockForUpdate()->first();
                if (! $variant) {
                    continue;
                }
                if ($variant->stock < $item->quantity) {
                    throw new InsufficientStockException($item->name, $variant->stock, $item->quantity);
                }
                $variant->decrement('stock', $item->quantity);
            }
            $order->forceFill(['stock_deducted' => true])->save();
        });
    }

    public function restore(Order $order): void
    {
        if (! $order->stock_deducted) {
            return;
        }

        DB::transaction(function () use ($order) {
            foreach ($order->items as $item) {
                if ($item->product_variant_id) {
                    ProductVariant::whereKey($item->product_variant_id)->lockForUpdate()->first()?->increment('stock', $item->quantity);
                }
            }
            $order->forceFill(['stock_deducted' => false])->save();
        });
    }
}
