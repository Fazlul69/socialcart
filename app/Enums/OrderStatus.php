<?php

namespace App\Enums;

/**
 * FR-3.1 order lifecycle:
 * New → Confirmed → Packed → Dispatched → Delivered, with Hold / Cancelled / Returned.
 */
enum OrderStatus: string
{
    case New = 'new';
    case Confirmed = 'confirmed';
    case Packed = 'packed';
    case Dispatched = 'dispatched';
    case Delivered = 'delivered';
    case Hold = 'hold';
    case Cancelled = 'cancelled';
    case Returned = 'returned';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    /** @return list<self> */
    public function allowedNext(): array
    {
        return match ($this) {
            self::New => [self::Confirmed, self::Hold, self::Cancelled],
            self::Confirmed => [self::Packed, self::Dispatched, self::Hold, self::Cancelled],
            self::Packed => [self::Dispatched, self::Confirmed, self::Hold, self::Cancelled],
            self::Dispatched => [self::Delivered, self::Returned, self::Hold],
            self::Hold => [self::New, self::Confirmed, self::Packed, self::Dispatched, self::Delivered, self::Returned, self::Cancelled],
            self::Delivered => [self::Returned],
            self::Cancelled => [self::New],
            self::Returned => [],
        };
    }

    public function canMoveTo(self $to): bool
    {
        return in_array($to, $this->allowedNext(), true);
    }

    /** Statuses in which confirmed stock is held against the order. */
    public function holdsStock(): bool
    {
        return in_array($this, [self::Confirmed, self::Packed, self::Dispatched, self::Delivered], true);
    }

    public function isFinal(): bool
    {
        return in_array($this, [self::Delivered, self::Cancelled, self::Returned], true);
    }

    public static function options(): array
    {
        return array_map(fn (self $s) => ['value' => $s->value, 'label' => $s->label()], self::cases());
    }
}
