<?php

namespace App\Http\Middleware;

use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SetTenantContext
{
    public function __construct(private TenantContext $context) {}

    public function handle(Request $request, Closure $next): Response
    {
        $tenant = $request->user()?->tenant;
        abort_unless($tenant, 403, 'Your account is not linked to a shop.');

        $this->context->set($tenant);

        return $next($request);
    }
}
