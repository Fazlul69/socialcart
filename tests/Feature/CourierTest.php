<?php

namespace Tests\Feature;

use App\Enums\CourierProvider;
use App\Models\CourierAccount;
use App\Models\Order;
use App\Models\Tenant;
use App\Services\OrderService;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CourierTest extends TestCase
{
    private function confirmedOrders(Tenant $shop, int $n): array
    {
        $product = $this->makeProduct($shop);
        $service = app(OrderService::class);
        $orders = [];
        for ($i = 0; $i < $n; $i++) {
            $order = $service->create($shop, $this->orderPayload($product, ['items' => [['variant_id' => $product->variants[0]->id, 'quantity' => 1]]]));
            $this->actingAsTenant($shop);
            $orders[] = $service->transition($order, \App\Enums\OrderStatus::Confirmed);
        }

        return $orders;
    }

    private function account(Tenant $shop, CourierProvider $provider, array $creds): CourierAccount
    {
        $this->actingAsTenant($shop);

        return CourierAccount::create(['provider' => $provider, 'credentials' => $creds, 'is_default' => true]);
    }

    public function test_credentials_are_encrypted_at_rest(): void
    {
        $shop = $this->makeShop();
        $acct = $this->account($shop, CourierProvider::Steadfast, ['api_key' => 'live-key-123', 'secret_key' => 'shh']);

        $raw = \DB::table('courier_accounts')->where('id', $acct->id)->value('credentials');
        $this->assertStringNotContainsString('live-key-123', $raw);
        $this->assertSame('live-key-123', $acct->fresh()->credential('api_key'));
    }

    public function test_bulk_booking_with_steadfast(): void
    {
        $shop = $this->makeShop();
        $owner = $this->makeUser($shop);
        $acct = $this->account($shop, CourierProvider::Steadfast, ['api_key' => 'k', 'secret_key' => 's']);
        [$o1, $o2] = $this->confirmedOrders($shop, 2);

        Http::fake([
            'portal.packzy.com/api/v1/create_order/bulk-order' => Http::response(['status' => 200, 'data' => [
                ['invoice' => $o1->number, 'consignment_id' => 111, 'tracking_code' => 'TRK1', 'status' => 'success'],
                ['invoice' => $o2->number, 'status' => 'error', 'error' => 'Invalid phone'],
            ]]),
        ]);

        $this->actingAs($owner)->post('/orders/bulk', ['ids' => [$o1->id, $o2->id], 'action' => 'book', 'courier_account_id' => $acct->id])
            ->assertSessionHas('success');

        Http::assertSent(fn (Request $r) => $r->hasHeader('Api-Key', 'k') && $r->hasHeader('Secret-Key', 's') && count($r->data()) === 2);

        $o1->refresh();
        $this->assertSame('111', $o1->consignment_id);
        $this->assertSame('TRK1', $o1->tracking_code);
        $this->assertSame('dispatched', $o1->status->value);
        $this->assertSame('booked', $o1->booking_state);

        $o2->refresh();
        $this->assertNull($o2->consignment_id);
        $this->assertSame('failed', $o2->booking_state);
        $this->assertSame('Invalid phone', $o2->booking_error);
        $this->assertSame('confirmed', $o2->status->value);
    }

    public function test_new_orders_are_not_booked(): void
    {
        $shop = $this->makeShop();
        $owner = $this->makeUser($shop);
        $acct = $this->account($shop, CourierProvider::Steadfast, ['api_key' => 'k', 'secret_key' => 's']);
        $order = app(OrderService::class)->create($shop, $this->orderPayload($this->makeProduct($shop)));
        Http::fake();

        $this->actingAs($owner)->post('/orders/bulk', ['ids' => [$order->id], 'action' => 'book', 'courier_account_id' => $acct->id])
            ->assertSessionHas('error');
        Http::assertNothingSent();
    }

    public function test_single_booking_with_pathao(): void
    {
        $shop = $this->makeShop();
        $owner = $this->makeUser($shop);
        $acct = $this->account($shop, CourierProvider::Pathao, ['client_id' => 'c', 'client_secret' => 's', 'username' => 'u@x.com', 'password' => 'p', 'store_id' => '77']);
        [$order] = $this->confirmedOrders($shop, 1);

        Http::fake([
            'api-hermes.pathao.com/aladdin/api/v1/issue-token' => Http::response(['access_token' => 'tok', 'expires_in' => 432000]),
            'api-hermes.pathao.com/aladdin/api/v1/orders' => Http::response(['code' => 200, 'data' => ['consignment_id' => 'DL121224', 'order_status' => 'Pending']]),
        ]);

        $this->actingAs($owner)->post('/orders/bulk', ['ids' => [$order->id], 'action' => 'book', 'courier_account_id' => $acct->id]);

        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/orders') && $r->hasHeader('Authorization', 'Bearer tok')
            && $r['store_id'] === 77 && $r['amount_to_collect'] === 1270);
        $this->assertSame('DL121224', $order->fresh()->consignment_id);
        $this->assertSame('dispatched', $order->fresh()->status->value);
    }

    public function test_steadfast_webhook_updates_status(): void
    {
        $shop = $this->makeShop();
        $acct = $this->account($shop, CourierProvider::Steadfast, ['api_key' => 'k', 'secret_key' => 's']);
        [$order] = $this->confirmedOrders($shop, 1);
        $order->forceFill(['courier_account_id' => $acct->id, 'consignment_id' => '555', 'courier_provider' => 'steadfast'])->save();
        app(OrderService::class)->transition($order, \App\Enums\OrderStatus::Dispatched);
        app(\App\Support\Tenancy\TenantContext::class)->set(null);

        $url = "/webhooks/steadfast/{$acct->uuid}";
        $payload = ['consignment_id' => 555, 'invoice' => $order->number, 'status' => 'delivered', 'cod_amount' => 1270, 'updated_at' => now()->toDateTimeString()];

        $this->postJson($url, $payload, ['Authorization' => 'Bearer wrong'])->assertUnauthorized();
        $this->assertSame('dispatched', $order->fresh()->status->value);

        $this->postJson($url, $payload, ['Authorization' => 'Bearer '.$acct->webhook_secret])->assertOk();
        $this->assertSame('delivered', $order->fresh()->status->value);
        $this->assertSame('delivered', $order->fresh()->courier_status);
        $this->assertNotNull($order->fresh()->delivered_at);
    }

    public function test_courier_return_restores_stock(): void
    {
        $shop = $this->makeShop();
        $acct = $this->account($shop, CourierProvider::Pathao, ['client_id' => 'c', 'client_secret' => 's', 'username' => 'u', 'password' => 'p', 'store_id' => '1']);
        [$order] = $this->confirmedOrders($shop, 1);
        $variant = $order->items[0]->variant;
        $this->assertSame(4, $variant->fresh()->stock);
        $order->forceFill(['courier_account_id' => $acct->id, 'consignment_id' => 'DL1', 'courier_provider' => 'pathao'])->save();
        app(OrderService::class)->transition($order, \App\Enums\OrderStatus::Dispatched);
        app(\App\Support\Tenancy\TenantContext::class)->set(null);

        $this->postJson("/webhooks/pathao/{$acct->uuid}", ['event' => 'order.returned', 'consignment_id' => 'DL1', 'order_status' => 'Return'], ['X-PATHAO-Signature' => $acct->webhook_secret])
            ->assertStatus(202);

        $this->assertSame('returned', $order->fresh()->status->value);
        $this->assertSame(5, $variant->fresh()->stock);
    }

    public function test_pathao_integration_handshake(): void
    {
        $shop = $this->makeShop();
        $acct = $this->account($shop, CourierProvider::Pathao, ['client_id' => 'c', 'client_secret' => 's', 'username' => 'u', 'password' => 'p', 'store_id' => '1']);

        $this->postJson("/webhooks/pathao/{$acct->uuid}", ['event' => 'webhook_integration'], ['X-Pathao-Merchant-Webhook-Integration-Secret' => 'abc'])
            ->assertStatus(202)
            ->assertHeader('X-Pathao-Merchant-Webhook-Integration-Secret', 'abc');
    }

    public function test_webhook_cannot_touch_another_shops_order(): void
    {
        $a = $this->makeShop('A');
        $b = $this->makeShop('B');
        $acctA = $this->account($a, CourierProvider::Steadfast, ['api_key' => 'k', 'secret_key' => 's']);
        $acctB = $this->account($b, CourierProvider::Steadfast, ['api_key' => 'k', 'secret_key' => 's']);
        [$orderB] = $this->confirmedOrders($b, 1);
        $orderB->forceFill(['courier_account_id' => $acctB->id, 'consignment_id' => '999'])->save();
        app(\App\Support\Tenancy\TenantContext::class)->set(null);

        $this->postJson("/webhooks/steadfast/{$acctA->uuid}", ['consignment_id' => 999, 'invoice' => 'x', 'status' => 'cancelled'], ['Authorization' => 'Bearer '.$acctA->webhook_secret])->assertOk();
        $this->assertSame('confirmed', Order::withoutGlobalScopes()->find($orderB->id)->status->value);
    }
}
