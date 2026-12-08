<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Order;
use App\Models\Plan;
use App\Models\User;
use App\Services\OrderService;
use Tests\TestCase;

class AuthAndTenancyTest extends TestCase
{
    public function test_registration_creates_shop_on_free_unlimited_plan(): void
    {
        $this->post('/register', [
            'shop_name' => 'Rangdhanu Fashion', 'name' => 'Fazila', 'email' => 'owner@shop.test',
            'phone' => '01711223344', 'password' => 'secret123', 'password_confirmation' => 'secret123',
        ])->assertRedirect('/dashboard');

        $user = User::where('email', 'owner@shop.test')->first();
        $this->assertSame(Role::Owner, $user->role);
        $this->assertSame('rangdhanu-fashion', $user->tenant->slug);
        $this->assertSame(Plan::FREE_UNLIMITED, $user->tenant->plan->slug);
        $this->assertNull($user->tenant->plan->monthly_order_quota);
    }

    public function test_sellers_cannot_see_each_others_orders(): void
    {
        $a = $this->makeShop('Shop A');
        $b = $this->makeShop('Shop B');
        $orderB = app(OrderService::class)->create($b, $this->orderPayload($this->makeProduct($b)));
        app(OrderService::class)->create($a, $this->orderPayload($this->makeProduct($a), ['customer_name' => 'Only In A']));

        $owner = $this->makeUser($a);
        $this->actingAs($owner)->get("/orders/{$orderB->id}")->assertNotFound();
        $this->actingAs($owner)->post("/orders/{$orderB->id}/status", ['status' => 'cancelled'])->assertNotFound();

        $this->actingAs($owner)->get('/orders')
            ->assertInertia(fn ($page) => $page->component('Orders/Index')->has('orders.data', 1)->where('orders.data.0.customer_name', 'Only In A'));

        $this->assertSame('new', Order::withoutGlobalScopes()->find($orderB->id)->status->value);
    }

    public function test_role_permissions(): void
    {
        $shop = $this->makeShop();
        $moderator = $this->makeUser($shop, Role::Moderator);
        $packer = $this->makeUser($shop, Role::Packer);
        $product = $this->makeProduct($shop);

        $this->actingAs($moderator)->get('/settings/couriers')->assertForbidden();
        $this->actingAs($moderator)->get('/products/create')->assertForbidden();
        $this->actingAs($moderator)->get('/products')->assertInertia(fn ($p) => $p->where('products.data.0.cost_price', null));
        $this->actingAs($moderator)->post('/orders', $this->orderPayload($product))->assertRedirect();

        $this->actingAs($packer)->get('/orders/create')->assertForbidden();
        $this->actingAs($packer)->post('/orders', $this->orderPayload($product))->assertForbidden();
        $this->actingAs($packer)->get('/orders')->assertOk();

        $order = Order::first();
        $this->actingAs($packer)->post("/orders/{$order->id}/status", ['status' => 'confirmed'])->assertForbidden();
        $this->actingAs($moderator)->post("/orders/{$order->id}/status", ['status' => 'confirmed'])->assertRedirect();
        $this->actingAs($moderator)->post("/orders/{$order->id}/status", ['status' => 'packed'])->assertForbidden();
        $this->actingAs($packer)->post("/orders/{$order->id}/status", ['status' => 'packed'])->assertRedirect();
        $this->assertSame('packed', $order->fresh()->status->value);
    }
}
