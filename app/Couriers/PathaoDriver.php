<?php

namespace App\Couriers;

use App\Enums\OrderStatus;
use App\Models\CourierAccount;
use App\Models\Order;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/**
 * Pathao Courier merchant API (aladdin/api/v1).
 * Auth: OAuth password grant -> bearer token (cached per courier account).
 * Webhook: X-PATHAO-Signature must equal the secret set in the Pathao panel;
 * the integration handshake expects X-Pathao-Merchant-Webhook-Integration-Secret back.
 */
class PathaoDriver implements CourierDriver
{
    public const LIVE_URL = 'https://api-hermes.pathao.com';

    public const SANDBOX_URL = 'https://courier-api-sandbox.pathao.com';

    public function __construct(private CourierAccount $account) {}

    private function baseUrl(): string
    {
        return $this->account->sandbox ? self::SANDBOX_URL : self::LIVE_URL;
    }

    private function token(): string
    {
        return Cache::remember("pathao-token:{$this->account->id}", now()->addHours(12), function () {
            $res = Http::baseUrl($this->baseUrl())->acceptJson()->timeout(20)->post('/aladdin/api/v1/issue-token', [
                'client_id' => $this->account->credential('client_id'),
                'client_secret' => $this->account->credential('client_secret'),
                'username' => $this->account->credential('username'),
                'password' => $this->account->credential('password'),
                'grant_type' => 'password',
            ]);
            $token = $res->json('access_token');
            if (! $res->successful() || ! $token) {
                throw new RuntimeException('Pathao login failed: '.($res->json('message') ?? 'HTTP '.$res->status()));
            }

            return $token;
        });
    }

    private function http(): PendingRequest
    {
        return Http::baseUrl($this->baseUrl())->withToken($this->token())->acceptJson()->timeout(20);
    }

    private function payload(Order $order): array
    {
        return [
            'store_id' => (int) $this->account->credential('store_id'),
            'merchant_order_id' => $order->number,
            'recipient_name' => mb_substr($order->customer_name, 0, 100),
            'recipient_phone' => $order->customer_phone,
            'recipient_address' => mb_substr($order->customer_address, 0, 220),
            'delivery_type' => 48, // normal delivery
            'item_type' => 2, // parcel
            'item_quantity' => max(1, (int) $order->items->sum('quantity')),
            'item_weight' => 0.5,
            'amount_to_collect' => (int) round((float) $order->cod_amount),
            'item_description' => mb_substr($order->itemSummary(), 0, 250),
            'special_instruction' => $order->notes ? mb_substr($order->notes, 0, 250) : null,
        ];
    }

    public function book(iterable $orders): array
    {
        $results = [];
        // Pathao's bulk endpoint answers asynchronously without consignment ids,
        // so we book one by one; BookParcels already runs off the request in a queue.
        foreach ($orders as $order) {
            $order->loadMissing('items');
            try {
                $res = $this->http()->post('/aladdin/api/v1/orders', $this->payload($order));
                $data = $res->json('data');
                $results[$order->id] = $res->successful() && isset($data['consignment_id'])
                    ? new ParcelResult(true, (string) $data['consignment_id'], (string) $data['consignment_id'], $data['order_status'] ?? 'Pending')
                    : ParcelResult::failed($this->errorFrom($res->json(), $res->status()));
            } catch (Throwable $e) {
                $results[$order->id] = ParcelResult::failed($e->getMessage());
            }
        }

        return $results;
    }

    public function fetchStatus(Order $order): ?string
    {
        if (! $order->consignment_id) {
            return null;
        }
        $res = $this->http()->get('/aladdin/api/v1/orders/'.$order->consignment_id.'/info');

        return $res->successful() ? $res->json('data.order_status') : null;
    }

    public function mapStatus(string $courierStatus): ?OrderStatus
    {
        $s = strtolower(str_replace(['order.', '_', '-'], ['', ' ', ' '], $courierStatus));

        return match (true) {
            str_contains($s, 'partial delivery'), str_contains($s, 'partial delivered') => OrderStatus::Delivered,
            str_contains($s, 'return'), str_contains($s, 'paid return') => OrderStatus::Returned,
            str_contains($s, 'delivered') => OrderStatus::Delivered,
            str_contains($s, 'hold') => OrderStatus::Hold,
            str_contains($s, 'pickup cancel') => OrderStatus::Cancelled,
            str_contains($s, 'pending'), str_contains($s, 'pickup'), str_contains($s, 'picked'),
            str_contains($s, 'transit'), str_contains($s, 'sorting'), str_contains($s, 'hub'),
            str_contains($s, 'assigned'), str_contains($s, 'created') => OrderStatus::Dispatched,
            default => null,
        };
    }

    public function verifyWebhook(Request $request, string $secret): bool
    {
        $header = $request->header('X-PATHAO-Signature');

        return $secret !== '' && is_string($header) && hash_equals($secret, $header);
    }

    public function parseWebhook(Request $request): array
    {
        return [
            'consignment_id' => $request->filled('consignment_id') ? (string) $request->input('consignment_id') : null,
            'invoice' => $request->input('merchant_order_id'),
            'status' => $request->input('order_status') ?? $request->input('event'),
        ];
    }

    private function errorFrom(?array $json, int $status): string
    {
        if (isset($json['errors']) && is_array($json['errors'])) {
            return collect($json['errors'])->flatten()->implode(' ');
        }

        return $json['message'] ?? "Pathao returned HTTP {$status}.";
    }
}
