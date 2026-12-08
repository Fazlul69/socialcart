<?php

namespace App\Models;

use App\Enums\DeliveryZone;
use App\Enums\OrderStatus;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Order extends Model
{
    use BelongsToTenant;

    protected $guarded = ['id', 'tenant_id'];

    protected function casts(): array
    {
        return [
            'status' => OrderStatus::class,
            'delivery_zone' => DeliveryZone::class,
            'subtotal' => 'decimal:2',
            'delivery_fee' => 'decimal:2',
            'discount' => 'decimal:2',
            'advance_paid' => 'decimal:2',
            'cod_amount' => 'decimal:2',
            'stock_deducted' => 'boolean',
            'confirmed_at' => 'datetime',
            'dispatched_at' => 'datetime',
            'delivered_at' => 'datetime',
            'handed_over_at' => 'datetime',
            'courier_updated_at' => 'datetime',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function statusLogs(): HasMany
    {
        return $this->hasMany(OrderStatusLog::class)->latest('id');
    }

    public function courierAccount(): BelongsTo
    {
        return $this->belongsTo(CourierAccount::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function recalculateTotals(): void
    {
        $this->subtotal = $this->items->sum(fn (OrderItem $i) => $i->quantity * $i->unit_price);
        $this->cod_amount = max(0, $this->subtotal + $this->delivery_fee - $this->discount - $this->advance_paid);
    }

    public function itemSummary(): string
    {
        return $this->items->map(fn (OrderItem $i) => "{$i->name} x{$i->quantity}")->implode(', ');
    }

    public function isBooked(): bool
    {
        return $this->consignment_id !== null;
    }
}
