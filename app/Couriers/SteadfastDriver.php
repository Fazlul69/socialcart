<?php

namespace App\Couriers;

use App\Enums\OrderStatus;
use App\Models\CourierAccount;
use App\Models\Order;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Steadfast (packzy) merchant API.
 * Auth: Api-Key + Secret-Key headers. Webhook: "Authorization: Bearer <token>".
 */
class SteadfastDriver implements CourierDriver
{
    public const BASE_URL = 'https://portal.packzy.com/api/v1';

    private const BULK_LIMIT = 500;

    public function __construct(private CourierAccount $account) {}

    private function http(): PendingRequest
    {
        return Http::baseUrl(config('services.steadfast.base_url', self::BASE_URL))
            ->withHeaders([
                'Api-Key' => (string) $this->account->credential('api_key'),
                'Secret-Key' => (string) $this->account->credential('secret_key'),
            ])
            ->acceptJson()
            ->timeout(20);
    }

    private function payload(Order $order): array
    {
        return [
            'invoice' => $order->number,
            'recipient_name' => mb_substr($order->customer_name, 0, 100),
            'recipient_phone' => $order->customer_phone,
            'recipient_address' => mb_substr($order->customer_address, 0, 250),
            'cod_amount' => (float) $order->cod_amount,
            'item_description' => mb_substr($order->itemSummary(), 0, 250),
            'note' => $order->notes ? mb_substr($order->notes, 0, 250) : null,
        ];
    }

    public function book(iterable $orders): array
    {
        $orders = collect($orders)->each->loadMissing('items');
        $results = [];

        try {
            if ($orders->count() === 1) {
                $order = $orders->first();
                $res = $this->http()->post('/create_order', $this->payload($order));
                $c = $res->json('consignment');
                $results[$order->id] = $res->successful() && $c
                    ? new ParcelResult(true, (string) $c['consignment_id'], $c['tracking_code'] ?? null, $c['status'] ?? null)
                    : ParcelResult::failed($this->errorFrom($res->json(), $res->status()));

                return $results;
            }

            foreach ($orders->chunk(self::BULK_LIMIT) as $chunk) {
                $byInvoice = $chunk->keyBy('number');
                $res = $this->http()->post('/create_order/bulk-order', $chunk->map(fn ($o) => $this->payload($o))->values()->all());

                foreach ((array) $res->json('data', []) as $row) {
                    $order = $byInvoice->get($row['invoice'] ?? null);
                    if (! $order) {
                        continue;
                    }
                    $results[$order->id] = ($row['status'] ?? null) === 'success'
                        ? new ParcelResult(true, (string) $row['consignment_id'], $row['tracking_code'] ?? null, 'in_review')
                        : ParcelResult::failed($row['error'] ?? 'Steadfast rejected this parcel.');
                }
                foreach ($chunk as $order) {
                    $results[$order->id] ??= ParcelResult::failed($this->errorFrom($res->json(), $res->status()));
                }
            }
        } catch (Throwable $e) {
            foreach ($orders as $order) {
                $results[$order->id] ??= ParcelResult::failed('Could not reach Steadfast: '.$e->getMessage());
            }
        }

        return $results;
    }

    public function fetchStatus(Order $order): ?string
    {
        if (! $order->consignment_id) {
            return null;
        }
        $res = $this->http()->get('/status_by_cid/'.$order->consignment_id);

        return $res->successful() ? $res->json('delivery_status') : null;
    }

    public function mapStatus(string $courierStatus): ?OrderStatus
    {
        return match ($courierStatus) {
            'delivered', 'partial_delivered' => OrderStatus::Delivered,
            'cancelled' => OrderStatus::Returned, // cancelled after pickup = parcel comes back
            'hold' => OrderStatus::Hold,
            'pending', 'in_review', 'delivered_approval_pending', 'partial_delivered_approval_pending',
            'cancelled_approval_pending', 'unknown_approval_pending' => OrderStatus::Dispatched,
            default => null,
        };
    }

    public function verifyWebhook(Request $request, string $secret): bool
    {
        $header = $request->header('Authorization');

        return $secret !== '' && is_string($header) && hash_equals('Bearer '.$secret, $header);
    }

    public function parseWebhook(Request $request): array
    {
        return [
            'consignment_id' => $request->filled('consignment_id') ? (string) $request->input('consignment_id') : null,
            'invoice' => $request->input('invoice'),
            'status' => $request->input('status') ?? $request->input('delivery_status'),
        ];
    }

    private function errorFrom(?array $json, int $status): string
    {
        if (isset($json['errors']) && is_array($json['errors'])) {
            return collect($json['errors'])->flatten()->implode(' ');
        }

        return $json['message'] ?? "Steadfast returned HTTP {$status}.";
    }
}
