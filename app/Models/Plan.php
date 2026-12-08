<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Plan extends Model
{
    public const FREE_UNLIMITED = 'free_unlimited';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['features' => 'array', 'is_default' => 'boolean'];
    }

    public static function default(): self
    {
        return static::where('is_default', true)->first()
            ?? static::firstOrCreate(
                ['slug' => self::FREE_UNLIMITED],
                ['name' => 'Free Unlimited', 'is_default' => true],
            );
    }
}
