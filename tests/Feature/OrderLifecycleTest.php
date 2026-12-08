<?php

namespace Tests\Feature;

use App\Models\Order;
use Tests\TestCase;

class OrderLifecycleTest extends TestCase
{
    public function test_create_confirm_cancel_moves_stock(): void
    {
        $shop = $this->makeShop();
        $owner = $this->makeUser($shop);
        $product = $this->makeProduct($shop);
        $variant = $product->variants[0]; // stock 5

        $this->actingAs($owner)->post('/orders', $this->orderPayload($product, ['customer_phone' => '+880 1712-345678']))->assertRedirect();
        $order = Order::first();

        $this->assertSame('SC-1001', $order->number);
        $this->assertSame('01712345678', $order->customer_phone);
        $this->assertEquals(2400, $order->subtotal);
        $this->assertEquals(70, $order->delivery_fee);
        $this->assertEquals(2470, $order->cod_amount);
        $this->assertSame(5, $variant->fresh()->stock);

        $this->actingAs($owner)->post("/orders/{$order->id}/status", ['status' => 'confirmed']);
        $this->assertSame(3, $variant->fresh()->stock);
        $this->assertTrue($order->fresh()->stock_deducted);

        $this->actingAs($owner)->post("/orders/{$order->id}/status", ['status' => 'cancelled']);
        $this->assertSame(5, $variant->fresh()->stock);
        $this->assertSame(3, $order->statusLogs()->count());
    }

    public function test_cannot_confirm_more_than_stock(): void
    {
        $shop = $this->makeShop();
        $owner = $this->makeUser($shop);
        $product = $this->makeProduct($shop);
        $large = $product->variants[1]; // stock 1

        $this->actingAs($owner)->post('/orders', $this->orderPayload($product, ['items' => [['variant_id' => $large->id, 'quantity' => 2]]]));
        $order = Order::first();

        $this->actingAs($owner)->post("/orders/{$order->id}/status", ['status' => 'confirmed'])->assertSessionHas('error');
        $this->assertSame('new', $order->fresh()->status->value);
        $this->assertSame(1, $large->fresh()->stock);
    }

    public function test_invalid_transition_is_rejected(): void
    {
        $shop = $this->makeShop();
        $owner = $this->makeUser($shop);
        $this->actingAs($owner)->post('/orders', $this->orderPayload($this->makeProduct($shop)));
        $order = Order::first();

        $this->actingAs($owner)->post("/orders/{$order->id}/status", ['status' => 'delivered'])->assertSessionHas('error');
        $this->assertSame('new', $order->fresh()->status->value);
    }

    public function test_bulk_confirm_and_validation_of_phone(): void
    {
        $shop = $this->makeShop();
        $owner = $this->makeUser($shop);
        $product = $this->makeProduct($shop);

        $this->actingAs($owner)->post('/orders', $this->orderPayload($product, ['customer_phone' => '12345']))
            ->assertSessionHasErrors('customer_phone');

        $this->actingAs($owner)->post('/orders', $this->orderPayload($product, ['items' => [['variant_id' => $product->variants[0]->id, 'quantity' => 1]]]));
        $this->actingAs($owner)->post('/orders', $this->orderPayload($product, ['items' => [['variant_id' => $product->variants[0]->id, 'quantity' => 1]]]));

        $this->actingAs($owner)->post('/orders/bulk', ['ids' => Order::pluck('id')->all(), 'action' => 'confirmed'])->assertSessionHas('success');
        $this->assertSame(2, Order::where('status', 'confirmed')->count());
        $this->assertSame(3, $product->variants[0]->fresh()->stock);
    }

    public function test_paste_endpoint_returns_parsed_fields_and_risk(): void
    {
        $shop = $this->makeShop();
        $owner = $this->makeUser($shop);

        $this->actingAs($owner)->postJson('/orders/parse', ['text' => "Name: Rahim\n01712345678\nMirpur 10, Dhaka"])
            ->assertOk()
            ->assertJsonPath('parsed.name', 'Rahim')
            ->assertJsonPath('parsed.phone', '01712345678')
            ->assertJsonPath('risk.level', 'new');
    }
}
