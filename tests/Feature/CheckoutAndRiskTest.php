<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Services\OrderService;
use App\Services\ReturnRiskService;
use Tests\TestCase;

class CheckoutAndRiskTest extends TestCase
{
    public function test_guest_checkout_creates_order_and_tracking_page(): void
    {
        $shop = $this->makeShop('Nakshi Ghor');
        $product = $this->makeProduct($shop);

        $this->get("/s/{$shop->slug}/{$product->slug}")->assertOk()->assertSee('Cotton Panjabi')->assertSee('Confirm order');

        $res = $this->post("/s/{$shop->slug}/{$product->slug}", [
            'variant_id' => $product->variants[0]->id, 'quantity' => 1,
            'customer_name' => 'Mitu', 'customer_phone' => '01812345678',
            'customer_address' => 'Zindabazar, Sylhet Sadar', 'delivery_zone' => 'outside_city', 'payment_method' => 'cod',
        ]);

        $order = Order::withoutGlobalScopes()->first();
        $res->assertRedirect("/s/{$shop->slug}/track/{$order->public_token}");
        $this->assertSame('checkout', $order->source);
        $this->assertEquals(1200 + 130, $order->cod_amount);

        $this->get("/s/{$shop->slug}/track/{$order->public_token}")->assertOk()->assertSee($order->number);
        $this->get("/s/{$shop->slug}/track/wrongtoken")->assertNotFound();
    }

    public function test_checkout_rejects_out_of_stock_and_bad_phone(): void
    {
        $shop = $this->makeShop();
        $product = $this->makeProduct($shop);
        $url = "/s/{$shop->slug}/{$product->slug}";
        $base = ['customer_name' => 'X', 'customer_address' => 'Mirpur 2, Dhaka 1216', 'delivery_zone' => 'inside_city', 'payment_method' => 'cod'];

        $this->post($url, $base + ['variant_id' => $product->variants[1]->id, 'quantity' => 3, 'customer_phone' => '01812345678'])->assertSessionHasErrors('quantity');
        $this->post($url, $base + ['variant_id' => $product->variants[0]->id, 'quantity' => 1, 'customer_phone' => '123'])->assertSessionHasErrors('customer_phone');
        $this->post($url, array_merge($base, ['variant_id' => $product->variants[0]->id, 'quantity' => 1, 'customer_phone' => '01812345678', 'payment_method' => 'bkash']))->assertSessionHasErrors('payment_reference');
        $this->assertSame(0, Order::withoutGlobalScopes()->count());
    }

    public function test_return_risk_is_pooled_across_shops_without_leaking_details(): void
    {
        $service = app(OrderService::class);
        $phone = '01999888777';
        foreach (['A', 'B'] as $i => $name) {
            $shop = $this->makeShop($name);
            $product = $this->makeProduct($shop);
            $this->actingAsTenant($shop);
            foreach ([OrderStatus::Returned, OrderStatus::Returned, OrderStatus::Delivered] as $status) {
                $order = $service->create($shop, $this->orderPayload($product, ['customer_phone' => $phone, 'items' => [['variant_id' => $product->variants[0]->id, 'quantity' => 1]]]));
                $service->transition($order, $status, force: true);
            }
        }

        $risk = app(ReturnRiskService::class)->check($phone, $shop->id);
        $this->assertSame('high', $risk['level']);
        $this->assertSame(2, $risk['delivered']);
        $this->assertSame(4, $risk['returned']);
        $this->assertSame(3, $risk['shop_orders']);
        $this->assertSame(['phone', 'level', 'total', 'delivered', 'returned', 'success_rate', 'shop_orders'], array_keys($risk));

        $this->assertSame('new', app(ReturnRiskService::class)->check('01700000000')['level']);
    }

    public function test_labels_render_with_barcode(): void
    {
        $shop = $this->makeShop();
        $owner = $this->makeUser($shop);
        $order = app(OrderService::class)->create($shop, $this->orderPayload($this->makeProduct($shop)));

        foreach (['3x2', '4x6', 'a4'] as $size) {
            $this->actingAs($owner)->get('/orders/labels?'.http_build_query(['ids' => [$order->id], 'size' => $size]))
                ->assertOk()->assertSee($order->number)->assertSee('<svg', false)->assertSee('COD');
        }
    }
}
