<?php

namespace App\Http\Controllers;

use App\Couriers\CourierManager;
use App\Jobs\ProcessCourierWebhook;
use App\Models\CourierAccount;
use Illuminate\Http\Request;

/**
 * FR-3.4: each courier account gets its own URL (/webhooks/{provider}/{uuid})
 * and its own secret, so a webhook can only ever touch that seller's orders.
 */
class CourierWebhookController extends Controller
{
    public function __invoke(Request $request, string $provider, string $account, CourierManager $couriers)
    {
        $acct = CourierAccount::withoutGlobalScopes()->where('uuid', $account)->where('provider', $provider)->first();
        if (! $acct) {
            return response()->json(['error' => 'Unknown account'], 404);
        }

        // Pathao's "connect webhook" handshake: echo the integration secret.
        if ($provider === 'pathao' && $request->input('event') === 'webhook_integration') {
            return response()->json(['status' => 202, 'message' => 'Webhook integration successful'], 202)
                ->header('X-Pathao-Merchant-Webhook-Integration-Secret', (string) $request->header('X-Pathao-Merchant-Webhook-Integration-Secret', ''));
        }

        $driver = $couriers->driver($acct);
        if (! $driver->verifyWebhook($request, (string) $acct->webhook_secret)) {
            return response()->json(['error' => 'Unauthorized'], 401);
        }

        $payload = $driver->parseWebhook($request);
        if ($payload['status'] && ($payload['consignment_id'] || $payload['invoice'])) {
            ProcessCourierWebhook::dispatch($acct->id, $payload['consignment_id'], $payload['invoice'], $payload['status']);
        }

        $response = response()->json(['status' => 'success'], $provider === 'pathao' ? 202 : 200);
        if ($provider === 'pathao') {
            $response->header('X-Pathao-Merchant-Webhook-Integration-Secret', (string) $request->header('X-Pathao-Merchant-Webhook-Integration-Secret', ''));
        }

        return $response;
    }
}
