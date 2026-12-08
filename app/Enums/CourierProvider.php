<?php

namespace App\Enums;

enum CourierProvider: string
{
    case Steadfast = 'steadfast';
    case Pathao = 'pathao';

    public function label(): string
    {
        return match ($this) {
            self::Steadfast => 'Steadfast',
            self::Pathao => 'Pathao',
        };
    }

    /** Credential fields the seller must provide. */
    public function credentialFields(): array
    {
        return match ($this) {
            self::Steadfast => ['api_key', 'secret_key'],
            self::Pathao => ['client_id', 'client_secret', 'username', 'password', 'store_id'],
        };
    }
}
