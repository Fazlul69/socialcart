<?php

namespace App\Couriers;

final class ParcelResult
{
    public function __construct(
        public readonly bool $ok,
        public readonly ?string $consignmentId = null,
        public readonly ?string $trackingCode = null,
        public readonly ?string $status = null,
        public readonly ?string $error = null,
    ) {}

    public static function failed(string $error): self
    {
        return new self(false, error: $error);
    }
}
