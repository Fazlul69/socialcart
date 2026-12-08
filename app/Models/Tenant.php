<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class Tenant extends Model
{
    protected $guarded = [];

    protected $attributes = [
        'inside_city_fee' => 70,
        'outside_city_fee' => 130,
        'city_name' => 'Dhaka',
        'order_sequence' => 0,
    ];

    protected function casts(): array
    {
        return ['inside_city_fee' => 'decimal:2', 'outside_city_fee' => 'decimal:2'];
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function courierAccounts(): HasMany
    {
        return $this->hasMany(CourierAccount::class);
    }

    public static function uniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'shop';
        $slug = $base;
        $i = 1;
        while (static::where('slug', $slug)->exists()) {
            $slug = $base.'-'.(++$i);
        }

        return $slug;
    }

    /** Next human-friendly order number, e.g. SC-1042. Safe under concurrency. */
    public function nextOrderNumber(): string
    {
        return DB::transaction(function () {
            $tenant = static::whereKey($this->id)->lockForUpdate()->first();
            $tenant->increment('order_sequence');

            return 'SC-'.(1000 + $tenant->order_sequence);
        });
    }

    public function deliveryFee(string $zone): float
    {
        return (float) ($zone === 'outside_city' ? $this->outside_city_fee : $this->inside_city_fee);
    }
}
