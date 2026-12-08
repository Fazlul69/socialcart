<?php

namespace App\Exceptions;

use RuntimeException;

class InsufficientStockException extends RuntimeException
{
    public function __construct(public string $item, public int $available, public int $requested)
    {
        parent::__construct("Not enough stock for {$item}: {$available} left, {$requested} needed.");
    }
}
