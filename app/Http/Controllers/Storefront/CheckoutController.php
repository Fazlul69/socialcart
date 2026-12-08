<?php

namespace App\Http\Controllers\Storefront;

use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Product;
use App\Models\Tenant;
use App\Services\OrderService;
use App\Services\PhoneNumber;
use App\Services\PlanGate;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * FR-2: one-page guest checkout links (/s/{shop}/{product}).
 * Server-rendered Blade with no JS framework, to load fast on 3G.
 */
class CheckoutController extends Controller
{
    public function __construct(private TenantContext $context) {}

    public function show(string $shop, string $product)
    {
        [$tenant, $item] = $this->resolve($shop, $product);

        return view('checkout.show', ['tenant' => $tenant, 'product' => $item]);
    }

    public function store(Request $request, string $shop, string $product, OrderService $orders, PlanGate $gate)
    {
        [$tenant, $item] = $this->resolve($shop, $product);

        // Honeypot field against bots posting fake COD orders.
        if (filled($request->input('website'))) {
            return redirect()->back();
        }

        $data = $request->validate([
            'variant_id' => ['required', 'integer', Rule::in($item->variants->pluck('id'))],
            'quantity' => 'required|integer|min:1|max:20',
            'customer_name' => 'required|string|max:100',
            'customer_phone' => ['required', 'string', function ($a, $v, $fail) {
                PhoneNumber::normalize($v) || $fail('Please enter your 11-digit mobile number (01XXXXXXXXX).');
            }],
            'customer_address' => 'required|string|min:8|max:500',
            'delivery_zone' => 'required|in:inside_city,outside_city',
            'payment_method' => 'required|in:cod,bkash,nagad',
            'payment_reference' => 'nullable|required_unless:payment_method,cod|string|max:60',
            'notes' => 'nullable|string|max:500',
        ], [], ['payment_reference' => 'transaction ID']);

        $variant = $item->variants->firstWhere('id', $data['variant_id']);
        if ($variant->stock < $data['quantity']) {
            return back()->withInput()->withErrors(['quantity' => $variant->stock > 0 ? "Only {$variant->stock} left in stock." : 'This option is out of stock.']);
        }
        if (! $gate->allows($tenant, PlanGate::ORDERS)) {
            return back()->withInput()->withErrors(['customer_name' => 'This shop cannot take new orders right now.']);
        }

        $order = $this->context->run($tenant, fn () => $orders->create($tenant, [
            ...$data,
            'source' => 'checkout',
            'notes' => trim(($data['notes'] ?? '').($data['payment_method'] !== 'cod' ? "\nAdvance via {$data['payment_method']}: {$data['payment_reference']} (verify)" : '')) ?: null,
            'items' => [['variant_id' => $variant->id, 'quantity' => $data['quantity']]],
        ]));

        return redirect()->route('checkout.track', [$tenant->slug, $order->public_token]);
    }

    public function track(string $shop, string $token)
    {
        $tenant = Tenant::where('slug', $shop)->firstOrFail();
        $order = Order::withoutGlobalScopes()->with('items')->where('tenant_id', $tenant->id)->where('public_token', $token)->firstOrFail();

        $steps = [OrderStatus::New, OrderStatus::Confirmed, OrderStatus::Packed, OrderStatus::Dispatched, OrderStatus::Delivered];

        return view('checkout.track', compact('tenant', 'order', 'steps'));
    }

    /** @return array{0: Tenant, 1: Product} */
    private function resolve(string $shop, string $product): array
    {
        $tenant = Tenant::where('slug', $shop)->firstOrFail();
        $item = Product::withoutGlobalScopes()
            ->with(['variants' => fn ($q) => $q->withoutGlobalScopes()->orderBy('id')])
            ->where('tenant_id', $tenant->id)->where('slug', $product)->where('is_active', true)
            ->firstOrFail();

        return [$tenant, $item];
    }
}
