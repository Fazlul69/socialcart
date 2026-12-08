<?php

namespace App\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProductVariant extends Model
{
    use BelongsToTenant;

    protected $guarded = ['id', 'tenant_id'];

    protected function casts(): array
    {
        return ['price' => 'decimal:2', 'cost_price' => 'decimal:2', 'stock' => 'integer'];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function orderItems(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function effectivePrice(): float
    {
        return (float) ($this->price ?? $this->product->price);
    }

    public function effectiveCost(): float
    {
        return (float) ($this->cost_price ?? $this->product->cost_price);
    }

    public function label(): string
    {
        $parts = array_filter([$this->size, $this->color]);

        return $parts ? implode(' / ', $parts) : 'Default';
    }

    public function displayName(): string
    {
        $label = $this->label();

        return $this->product->name.($label === 'Default' ? '' : " ({$label})");
    }
}
