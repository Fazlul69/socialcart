<?php

namespace App\Http\Controllers;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\ProductVariant;
use Illuminate\Http\Request;
use Inertia\Inertia;

class DashboardController extends Controller
{
    public function __invoke(Request $request)
    {
        $counts = Order::selectRaw('status, count(*) as c')->groupBy('status')->pluck('c', 'status');
        $today = Order::whereDate('created_at', today());

        return Inertia::render('Dashboard', [
            'counts' => collect(OrderStatus::cases())->mapWithKeys(fn ($s) => [$s->value => (int) ($counts[$s->value] ?? 0)]),
            'today' => [
                'orders' => (clone $today)->count(),
                'value' => (float) (clone $today)->whereNotIn('status', ['cancelled'])->sum('cod_amount'),
            ],
            'codInTransit' => $request->user()->canDo('finance.view')
                ? (float) Order::where('status', OrderStatus::Dispatched)->sum('cod_amount') : null,
            'lowStock' => ProductVariant::with('product:id,name')->where('stock', '<=', 3)->orderBy('stock')->limit(8)->get()
                ->map(fn ($v) => ['id' => $v->id, 'name' => $v->displayName(), 'sku' => $v->sku, 'stock' => $v->stock]),
            'failedBookings' => Order::where('booking_state', 'failed')->count(),
        ]);
    }
}
