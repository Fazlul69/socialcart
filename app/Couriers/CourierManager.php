<?php

namespace App\Couriers;

use App\Enums\CourierProvider;
use App\Models\CourierAccount;

class CourierManager
{
    public function driver(CourierAccount $account): CourierDriver
    {
        return match ($account->provider) {
            CourierProvider::Steadfast => new SteadfastDriver($account),
            CourierProvider::Pathao => new PathaoDriver($account),
        };
    }
}
