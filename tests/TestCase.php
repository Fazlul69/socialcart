<?php

namespace Tests;

use App\Enums\Role;
use App\Models\Plan;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Str;

abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    protected function makeShop(string $name = 'Test Shop'): Tenant
    {
        return Tenant::create([
            'plan_id' => Plan::default()->id,
            'name' => $name,
            'slug' => Tenant::uniqueSlug($name),
            'phone' => '01711000000',
        ]);
    }

    protected function makeUser(Tenant $tenant, Role $role = Role::Owner): User
    {
        return User::create([
            'tenant_id' => $tenant->id,
            'name' => ucfirst($role->value).' '.Str::random(4),
            'email' => Str::random(8).'@example.test',
            'password' => 'password',
            'role' => $role,
        ]);
    }

    /** A product with two variants (M: stock 5, L: stock 1). */
    protected function makeProduct(Tenant $tenant, string $name = 'Cotton Panjabi', float $price = 1200): Product
    {
        $product = Product::withoutGlobalScopes()->forceCreate([
            'tenant_id' => $tenant->id, 'name' => $name, 'slug' => Str::slug($name).'-'.Str::random(4),
            'price' => $price, 'cost_price' => 700,
        ]);
        foreach ([['M', 5], ['L', 1]] as [$size, $stock]) {
            ProductVariant::withoutGlobalScopes()->forceCreate([
                'tenant_id' => $tenant->id, 'product_id' => $product->id,
                'sku' => strtoupper(Str::random(6)).'-'.$size, 'size' => $size, 'color' => 'White', 'stock' => $stock,
            ]);
        }

        return $product->setRelation('variants', ProductVariant::withoutGlobalScopes()->where('product_id', $product->id)->orderBy('id')->get());
    }

    protected function actingAsTenant(Tenant $tenant): void
    {
        app(TenantContext::class)->set($tenant);
    }

    protected function orderPayload(Product $product, array $overrides = []): array
    {
        return array_replace([
            'customer_name' => 'Rahim Uddin',
            'customer_phone' => '01712345678',
            'customer_address' => 'House 12, Road 5, Mirpur 10, Dhaka',
            'delivery_zone' => 'inside_city',
            'payment_method' => 'cod',
            'items' => [['variant_id' => $product->variants[0]->id, 'quantity' => 2]],
        ], $overrides);
    }
}
