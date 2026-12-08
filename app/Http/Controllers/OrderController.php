<?php

namespace App\Http\Controllers;

use App\Enums\OrderStatus;
use App\Exceptions\InsufficientStockException;
use App\Exceptions\InvalidTransitionException;
use App\Models\CourierAccount;
use App\Models\Order;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\BookingService;
use App\Services\OrderService;
use App\Services\PasteOrderParser;
use App\Services\PhoneNumber;
use App\Services\PlanGate;
use App\Services\ReturnRiskService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class OrderController extends Controller
{
    public function __construct(private OrderService $orders) {}

    public function index(Request $request)
    {
        $filters = $request->only('status', 'q', 'booking');

        $orders = Order::with('items')
            ->when($filters['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->when($filters['booking'] ?? null, fn ($q, $b) => $q->where('booking_state', $b))
            ->when($filters['q'] ?? null, function ($q, $term) {
                $q->where(fn ($q) => $q->where('number', 'like', "%{$term}%")
                    ->orWhere('customer_phone', 'like', "%{$term}%")
                    ->orWhere('customer_name', 'like', "%{$term}%")
                    ->orWhere('consignment_id', $term));
            })
            ->latest('id')->paginate(50)->withQueryString()
            ->through(fn (Order $o) => $this->row($o));

        return Inertia::render('Orders/Index', [
            'orders' => $orders,
            'filters' => $filters,
            'statuses' => OrderStatus::options(),
            'couriers' => $this->courierOptions(),
        ]);
    }

    public function create(Request $request)
    {
        return Inertia::render('Orders/Create', $this->formProps($request));
    }

    public function store(Request $request, PlanGate $gate)
    {
        $tenant = $request->user()->tenant;
        abort_unless($gate->allows($tenant, PlanGate::ORDERS), 402, 'Your plan\'s monthly order limit is reached.');

        $data = $this->validated($request);
        $order = $this->orders->create($tenant, $data, $request->user());

        if ($request->boolean('confirm')) {
            try {
                $this->orders->transition($order, OrderStatus::Confirmed, $request->user());
            } catch (InsufficientStockException $e) {
                return redirect()->route('orders.show', $order)->with('error', 'Order saved as New. '.$e->getMessage());
            }
        }

        return redirect()->route($request->boolean('another') ? 'orders.create' : 'orders.show', $request->boolean('another') ? [] : $order)
            ->with('success', "Order {$order->number} created.");
    }

    public function show(Request $request, Order $order, ReturnRiskService $risk)
    {
        $order->load(['items', 'statusLogs.user:id,name', 'courierAccount']);
        $showCost = $request->user()->canDo('finance.view');

        return Inertia::render('Orders/Show', [
            ...$this->formProps($request),
            'order' => [
                ...$this->row($order),
                'customer_address' => $order->customer_address,
                'delivery_zone' => $order->delivery_zone->value,
                'subtotal' => $order->subtotal,
                'delivery_fee' => $order->delivery_fee,
                'discount' => $order->discount,
                'advance_paid' => $order->advance_paid,
                'payment_method' => $order->payment_method,
                'payment_reference' => $order->payment_reference,
                'notes' => $order->notes,
                'stock_deducted' => $order->stock_deducted,
                'tracking_url' => route('checkout.track', [$request->user()->tenant->slug, $order->public_token]),
                'items' => $order->items->map(fn ($i) => [
                    'variant_id' => $i->product_variant_id, 'name' => $i->name, 'quantity' => $i->quantity,
                    'unit_price' => $i->unit_price, 'unit_cost' => $showCost ? $i->unit_cost : null,
                ]),
                'logs' => $order->statusLogs->map(fn ($l) => [
                    'from' => $l->from, 'to' => $l->to, 'note' => $l->note, 'by' => $l->user?->name ?? 'System', 'at' => $l->created_at?->toDateTimeString(),
                ]),
                'next' => collect($order->status->allowedNext())
                    ->filter(fn ($s) => $this->canMove($request->user(), $s))
                    ->map(fn ($s) => ['value' => $s->value, 'label' => $s->label()])->values(),
            ],
            'risk' => $risk->check($order->customer_phone, $order->tenant_id),
        ]);
    }

    public function update(Request $request, Order $order)
    {
        $this->orders->update($order, $this->validated($request, $order));

        return back()->with('success', 'Order updated.');
    }

    public function transition(Request $request, Order $order)
    {
        $data = $request->validate(['status' => ['required', Rule::enum(OrderStatus::class)], 'note' => 'nullable|string|max:250']);
        $to = OrderStatus::from($data['status']);
        abort_unless($this->canMove($request->user(), $to), 403, 'Your role cannot set this status.');

        try {
            $this->orders->transition($order, $to, $request->user(), $data['note'] ?? null);
        } catch (InvalidTransitionException|InsufficientStockException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', "{$order->number} is now {$to->label()}.");
    }

    /** Bulk actions from the order list: confirm, pack, cancel, hand over, book courier. */
    public function bulk(Request $request, BookingService $booking)
    {
        $data = $request->validate([
            'ids' => 'required|array|min:1|max:500',
            'ids.*' => 'integer',
            'action' => 'required|in:confirmed,packed,cancelled,handover,book',
            'courier_account_id' => 'required_if:action,book|nullable|integer',
        ]);
        $user = $request->user();
        $orders = Order::with('items')->whereIn('id', $data['ids'])->get();

        if ($data['action'] === 'book') {
            abort_unless($user->canDo('orders.dispatch'), 403);
            $account = CourierAccount::findOrFail($data['courier_account_id']);
            $result = $booking->queue($orders, $account, $user);

            return back()->with($result['queued'] ? 'success' : 'error', trim(
                ($result['queued'] ? "{$result['queued']} parcel(s) sent to {$account->provider->label()}. Tracking IDs appear in a few seconds. " : 'Nothing was booked. ')
                .($result['skipped'] ? 'Skipped: '.implode('; ', array_slice($result['skipped'], 0, 5)) : '')
            ));
        }

        if ($data['action'] === 'handover') {
            abort_unless($user->canDo('orders.fulfil'), 403);
            $n = Order::whereIn('id', $data['ids'])->whereNotNull('consignment_id')->whereNull('handed_over_at')->update(['handed_over_at' => now()]);

            return back()->with('success', "{$n} parcel(s) marked as handed over to the courier.");
        }

        $to = OrderStatus::from($data['action']);
        abort_unless($this->canMove($user, $to), 403);
        $done = 0;
        $errors = [];
        foreach ($orders as $order) {
            try {
                $this->orders->transition($order, $to, $user);
                $done++;
            } catch (InvalidTransitionException|InsufficientStockException $e) {
                $errors[] = "{$order->number}: {$e->getMessage()}";
            }
        }

        return back()->with($errors ? 'error' : 'success', "{$done} order(s) set to {$to->label()}.".($errors ? ' '.implode(' ', array_slice($errors, 0, 5)) : ''));
    }

    public function parse(Request $request, PasteOrderParser $parser, ReturnRiskService $risk)
    {
        $data = $request->validate(['text' => 'required|string|max:5000']);
        $parsed = $parser->parse($data['text'], $request->user()->tenant->city_name);

        return response()->json([
            'parsed' => $parsed,
            'risk' => $parsed['phone'] ? $risk->check($parsed['phone'], $request->user()->tenant_id) : null,
        ]);
    }

    public function risk(Request $request, ReturnRiskService $risk)
    {
        $request->validate(['phone' => 'required|string|max:20']);

        return response()->json($risk->check($request->input('phone'), $request->user()->tenant_id));
    }

    private function canMove(User $user, OrderStatus $to): bool
    {
        return match ($to) {
            OrderStatus::New, OrderStatus::Confirmed, OrderStatus::Cancelled, OrderStatus::Hold => $user->canDo('orders.confirm'),
            OrderStatus::Packed, OrderStatus::Dispatched => $user->canDo('orders.fulfil'),
            OrderStatus::Delivered, OrderStatus::Returned => $user->canDo('orders.settle'),
        };
    }

    private function validated(Request $request, ?Order $order = null): array
    {
        $tenantId = $request->user()->tenant_id;
        $data = $request->validate([
            'customer_name' => 'required|string|max:100',
            'customer_phone' => ['required', 'string', function ($attr, $value, $fail) {
                if (! PhoneNumber::normalize($value)) {
                    $fail('Enter an 11-digit Bangladeshi mobile number, like 01712345678.');
                }
            }],
            'customer_address' => 'required|string|min:8|max:500',
            'delivery_zone' => 'required|in:inside_city,outside_city',
            'delivery_fee' => 'nullable|numeric|min:0',
            'discount' => 'nullable|numeric|min:0',
            'advance_paid' => 'nullable|numeric|min:0',
            'payment_method' => 'required|in:cod,bkash,nagad',
            'payment_reference' => 'nullable|string|max:60',
            'notes' => 'nullable|string|max:1000',
            'source' => 'nullable|in:manual,paste',
            'items' => 'required|array|min:1',
            'items.*.variant_id' => ['required', 'integer', Rule::exists('product_variants', 'id')->where('tenant_id', $tenantId)],
            'items.*.quantity' => 'required|integer|min:1|max:999',
            'items.*.unit_price' => 'nullable|numeric|min:0',
        ]);
        $data['discount'] ??= 0;
        $data['advance_paid'] ??= 0;

        return $data;
    }

    private function formProps(Request $request): array
    {
        $tenant = $request->user()->tenant;

        return [
            'variants' => ProductVariant::with('product:id,name,price,cost_price,is_active')
                ->whereHas('product', fn ($q) => $q->where('is_active', true))
                ->get()
                ->map(fn ($v) => ['id' => $v->id, 'name' => $v->displayName(), 'sku' => $v->sku, 'price' => $v->effectivePrice(), 'stock' => $v->stock])
                ->sortBy('name')->values(),
            'fees' => ['inside_city' => (float) $tenant->inside_city_fee, 'outside_city' => (float) $tenant->outside_city_fee],
            'city' => $tenant->city_name,
        ];
    }

    private function courierOptions(): array
    {
        return CourierAccount::orderByDesc('is_default')->get()
            ->map(fn ($a) => ['id' => $a->id, 'label' => $a->label ?: $a->provider->label(), 'provider' => $a->provider->value, 'is_default' => $a->is_default])
            ->all();
    }

    private function row(Order $o): array
    {
        return [
            'id' => $o->id,
            'number' => $o->number,
            'status' => $o->status->value,
            'source' => $o->source,
            'customer_name' => $o->customer_name,
            'customer_phone' => $o->customer_phone,
            'cod_amount' => $o->cod_amount,
            'items' => $o->itemSummary(),
            'courier' => $o->courier_provider,
            'consignment_id' => $o->consignment_id,
            'tracking_code' => $o->tracking_code,
            'courier_status' => $o->courier_status,
            'booking_state' => $o->booking_state,
            'booking_error' => $o->booking_error,
            'handed_over' => $o->handed_over_at !== null,
            'created_at' => $o->created_at?->format('d M, h:i A'),
        ];
    }
}
