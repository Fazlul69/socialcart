@extends('checkout.layout')
@section('title', 'Order '.$order->number)
@section('content')
@php $status = $order->status; $idx = array_search($status, $steps, true); @endphp
<div class="card">
    @if ($order->created_at->gt(now()->subMinutes(10)) && $status->value === 'new')
        <p style="margin:0 0 8px;font-weight:700;color:#0f766e">✅ Thank you! Your order is placed.</p>
        <p class="muted" style="margin:0 0 8px">The shop will call you to confirm before sending it.</p>
    @endif
    <h1>Order {{ $order->number }}</h1>
    <p class="muted">{{ $order->created_at->format('d M Y, h:i A') }}</p>
    @foreach ($order->items as $item)
        <div class="sum"><span>{{ $item->name }} × {{ $item->quantity }}</span><span>৳{{ number_format($item->unit_price * $item->quantity) }}</span></div>
    @endforeach
    <div class="sum"><span>Delivery</span><span>৳{{ number_format($order->delivery_fee) }}</span></div>
    @if ($order->advance_paid > 0)<div class="sum"><span>Paid in advance</span><span>−৳{{ number_format($order->advance_paid) }}</span></div>@endif
    <div class="sum total"><span>Pay on delivery</span><span>৳{{ number_format($order->cod_amount) }}</span></div>
</div>
<div class="card">
    @if (in_array($status->value, ['cancelled', 'returned', 'hold']))
        <p><span class="badge">{{ $status->label() }}</span></p>
    @else
        <ul class="steps">
            @foreach ($steps as $i => $step)
                <li class="{{ $idx !== false && $i <= $idx ? 'done' : '' }}">{{ $step === \App\Enums\OrderStatus::New ? 'Order placed' : $step->label() }}</li>
            @endforeach
        </ul>
    @endif
    @if ($order->tracking_code)
        <p class="muted">Courier: {{ ucfirst($order->courier_provider) }} · Tracking {{ $order->tracking_code }}</p>
    @endif
</div>
@endsection
