<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Labels · {{ $tenant->name }}</title>
@php
    $dims = ['3x2' => ['3in', '2in'], '4x6' => ['4in', '6in'], 'a4' => ['210mm', '297mm']][$size];
@endphp
<style>
    @page { size: {{ $dims[0] }} {{ $dims[1] }}; margin: 0; }
    * { box-sizing: border-box; }
    body { margin: 0; font-family: system-ui, "Noto Sans Bengali", sans-serif; color: #000; background: #e5e7eb; }
    .toolbar { position: sticky; top: 0; background: #0f766e; color: #fff; padding: 10px 14px; display: flex; gap: 10px; align-items: center; flex-wrap: wrap; }
    .toolbar a, .toolbar button { color: #fff; background: #115e59; border: 0; padding: 6px 10px; border-radius: 6px; text-decoration: none; font: inherit; cursor: pointer; }
    .toolbar a.on { background: #fff; color: #0f766e; }
    .label { width: {{ $dims[0] }}; height: {{ $dims[1] }}; background: #fff; margin: 12px auto; padding: {{ $size === '3x2' ? '0.08in' : '0.15in' }}; overflow: hidden; page-break-after: always; display: flex; flex-direction: column; }
    .label:last-child { page-break-after: auto; }
    .head { display: flex; justify-content: space-between; font-weight: 700; border-bottom: 1px solid #000; padding-bottom: 2px; }
    .to { margin-top: 4px; }
    .to .name { font-weight: 700; }
    .cod { font-size: {{ $size === '3x2' ? '14px' : '22px' }}; font-weight: 800; border: 2px solid #000; padding: 2px 6px; display: inline-block; margin-top: 4px; }
    .bc { margin-top: auto; text-align: center; }
    .bc svg { max-width: 100%; height: {{ $size === '3x2' ? '34px' : '60px' }}; }
    .bc .code { font-family: monospace; font-size: 11px; }
    .small { font-size: {{ $size === '3x2' ? '9px' : '12px' }}; }
    body.s3x2 .label { font-size: 9.5px; line-height: 1.2; }
    body.s4x6 .label { font-size: 13px; line-height: 1.35; }
    table { width: 100%; border-collapse: collapse; margin-top: 10px; font-size: 13px; }
    th, td { border-bottom: 1px solid #ccc; text-align: left; padding: 5px 4px; }
    td.r, th.r { text-align: right; }
    @media print { body { background: #fff; } .toolbar { display: none; } .label { margin: 0; } }
</style>
</head>
<body class="s{{ $size }}">
<div class="toolbar">
    <strong>{{ $orders->count() }} label(s)</strong>
    @foreach (['3x2' => '3×2 in', '4x6' => '4×6 in', 'a4' => 'A4 packing slip'] as $key => $name)
        <a class="{{ $size === $key ? 'on' : '' }}" href="{{ request()->fullUrlWithQuery(['size' => $key]) }}">{{ $name }}</a>
    @endforeach
    <button onclick="window.print()">Print</button>
</div>

@foreach ($orders as $order)
    @php $bc = $barcodes[$order->id]; @endphp
    <div class="label">
        <div class="head"><span>{{ $tenant->name }}</span><span>{{ $order->number }}</span></div>
        <div class="to">
            <div class="small">To:</div>
            <div class="name">{{ $order->customer_name }} · {{ $order->customer_phone }}</div>
            <div>{{ \Illuminate\Support\Str::limit($order->customer_address, $size === '3x2' ? 90 : 220) }}</div>
        </div>
        <div><span class="cod">COD ৳{{ number_format($order->cod_amount) }}</span>
            @if ($order->courier_provider)<span class="small"> {{ ucfirst($order->courier_provider) }}</span>@endif
        </div>

        @if ($size !== '3x2')
            <table>
                <thead><tr><th>Item</th><th class="r">Qty</th>@if ($size === 'a4')<th class="r">Price</th>@endif</tr></thead>
                <tbody>
                @foreach ($order->items as $item)
                    <tr><td>{{ $item->name }}</td><td class="r">{{ $item->quantity }}</td>@if ($size === 'a4')<td class="r">৳{{ number_format($item->unit_price * $item->quantity) }}</td>@endif</tr>
                @endforeach
                @if ($size === 'a4')
                    <tr><td>Delivery</td><td></td><td class="r">৳{{ number_format($order->delivery_fee) }}</td></tr>
                    @if ($order->discount > 0)<tr><td>Discount</td><td></td><td class="r">−৳{{ number_format($order->discount) }}</td></tr>@endif
                    @if ($order->advance_paid > 0)<tr><td>Advance paid</td><td></td><td class="r">−৳{{ number_format($order->advance_paid) }}</td></tr>@endif
                    <tr><th>Collect on delivery</th><th></th><th class="r">৳{{ number_format($order->cod_amount) }}</th></tr>
                @endif
                </tbody>
            </table>
            @if ($order->notes)<p class="small">Note: {{ \Illuminate\Support\Str::limit($order->notes, 160) }}</p>@endif
        @else
            <div class="small">{{ \Illuminate\Support\Str::limit($order->itemSummary(), 70) }}</div>
        @endif

        <div class="bc">{!! $bc['svg'] !!}<div class="code">{{ $bc['code'] }}</div></div>
        @if ($size !== '3x2' && $tenant->phone)<div class="small" style="text-align:center">From {{ $tenant->name }} · {{ $tenant->phone }}</div>@endif
    </div>
@endforeach
</body>
</html>
