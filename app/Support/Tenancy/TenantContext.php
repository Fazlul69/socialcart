<?php

namespace App\Support\Tenancy;

use App\Models\Tenant;

/**
 * Holds the tenant for the current request or job. Every tenant-owned model
 * is scoped to it (see BelongsToTenant), so one seller can never read another
 * seller's customers, orders, courier keys or finances.
 */
class TenantContext
{
    private ?Tenant $tenant = null;

    public function set(?Tenant $tenant): void
    {
        $this->tenant = $tenant;
    }

    public function get(): ?Tenant
    {
        return $this->tenant;
    }

    public function id(): ?int
    {
        return $this->tenant?->id;
    }

    public function has(): bool
    {
        return $this->tenant !== null;
    }

    /** Run a callback as a given tenant (queue jobs, webhooks). */
    public function run(Tenant $tenant, callable $callback): mixed
    {
        $previous = $this->tenant;
        $this->tenant = $tenant;

        try {
            return $callback();
        } finally {
            $this->tenant = $previous;
        }
    }
}
