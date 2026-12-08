<?php

namespace App\Enums;

enum DeliveryZone: string
{
    case InsideCity = 'inside_city';
    case OutsideCity = 'outside_city';

    public function label(): string
    {
        return $this === self::InsideCity ? 'Inside city' : 'Outside city';
    }
}
