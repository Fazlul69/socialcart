<?php

namespace App\Enums;

enum Role: string
{
    case Owner = 'owner';
    case Moderator = 'moderator';
    case Packer = 'packer';
    case SuperAdmin = 'super_admin';

    public function label(): string
    {
        return match ($this) {
            self::Owner => 'Shop owner',
            self::Moderator => 'Page moderator / sales agent',
            self::Packer => 'Packing & dispatch staff',
            self::SuperAdmin => 'Platform super admin',
        };
    }

    /** Abilities per role (section 2 of the SRS). */
    public function abilities(): array
    {
        return match ($this) {
            self::Owner, self::SuperAdmin => ['*'],
            self::Moderator => ['orders.view', 'orders.create', 'orders.update', 'orders.confirm', 'products.view', 'risk.check'],
            self::Packer => ['orders.view', 'orders.fulfil', 'orders.dispatch', 'labels.print', 'products.view'],
        };
    }

    public function can(string $ability): bool
    {
        $abilities = $this->abilities();

        return in_array('*', $abilities, true) || in_array($ability, $abilities, true);
    }
}
