@extends('checkout.layout')
@section('title', $product->name)
@section('content')
@php
    $first = $product->variants->firstWhere('stock', '>', 0) ?? $product->variants->first();
    $selected = (int) old('variant_id', $first?->id);
    $hasOptions = $product->variants->count() > 1 || ($first && ($first->size || $first->color));
@endphp
<div class="card">
    @if ($product->image_path)
        <img class="hero" src="{{ asset('storage/'.$product->image_path) }}" alt="{{ $product->name }}" loading="eager">
    @endif
    <h1>{{ $product->name }}</h1>
    <div class="price">৳{{ number_format((float) $product->price) }}</div>
    @if ($product->description)<p class="muted">{{ $product->description }}</p>@endif
</div>

<form class="card" method="POST" action="{{ route('checkout.store', [$tenant->slug, $product->slug]) }}" id="f">
    @csrf
    <input type="text" name="website" value="" style="display:none" tabindex="-1" autocomplete="off">

    @if ($hasOptions)
        <label>Choose option</label>
        <div class="opts">
            @foreach ($product->variants as $v)
                @php $vp = (float) ($v->price ?? $product->price); @endphp
                <label class="opt {{ $v->stock < 1 ? 'out' : '' }}" style="margin:0;font-weight:400">
                    <input type="radio" name="variant_id" value="{{ $v->id }}" data-price="{{ $vp }}" {{ $selected === $v->id ? 'checked' : '' }} {{ $v->stock < 1 ? 'disabled' : '' }}>
                    <span>{{ $v->label() }}@if ($vp != (float) $product->price) · ৳{{ number_format($vp) }}@endif</span>
                </label>
            @endforeach
        </div>
    @else
        <input type="hidden" name="variant_id" value="{{ $first?->id }}" data-price="{{ (float) ($first?->price ?? $product->price) }}">
    @endif
    @error('variant_id')<div class="err">{{ $message }}</div>@enderror

    <label for="qty">Quantity</label>
    <input id="qty" type="number" name="quantity" min="1" max="20" value="{{ old('quantity', 1) }}" inputmode="numeric">
    @error('quantity')<div class="err">{{ $message }}</div>@enderror

    <label for="name">Your name</label>
    <input id="name" name="customer_name" value="{{ old('customer_name') }}" autocomplete="name" required>
    @error('customer_name')<div class="err">{{ $message }}</div>@enderror

    <label for="phone">Mobile number</label>
    <input id="phone" name="customer_phone" value="{{ old('customer_phone') }}" inputmode="tel" placeholder="01XXXXXXXXX" autocomplete="tel" required>
    @error('customer_phone')<div class="err">{{ $message }}</div>@enderror

    <label for="addr">Full delivery address</label>
    <textarea id="addr" name="customer_address" placeholder="House, road, area, thana, district" required>{{ old('customer_address') }}</textarea>
    @error('customer_address')<div class="err">{{ $message }}</div>@enderror

    <label>Delivery area</label>
    <div class="opts">
        <label class="opt" style="margin:0;font-weight:400"><input type="radio" name="delivery_zone" value="inside_city" data-fee="{{ (float) $tenant->inside_city_fee }}" {{ old('delivery_zone', 'inside_city') === 'inside_city' ? 'checked' : '' }}><span>Inside {{ $tenant->city_name }} · ৳{{ number_format((float) $tenant->inside_city_fee) }}</span></label>
        <label class="opt" style="margin:0;font-weight:400"><input type="radio" name="delivery_zone" value="outside_city" data-fee="{{ (float) $tenant->outside_city_fee }}" {{ old('delivery_zone') === 'outside_city' ? 'checked' : '' }}><span>Outside {{ $tenant->city_name }} · ৳{{ number_format((float) $tenant->outside_city_fee) }}</span></label>
    </div>

    <label>Payment</label>
    <div class="opts">
        <label class="opt" style="margin:0;font-weight:400"><input type="radio" name="payment_method" value="cod" {{ old('payment_method', 'cod') === 'cod' ? 'checked' : '' }}><span>Cash on delivery</span></label>
        <label class="opt" style="margin:0;font-weight:400"><input type="radio" name="payment_method" value="bkash" {{ old('payment_method') === 'bkash' ? 'checked' : '' }}><span>bKash advance</span></label>
        <label class="opt" style="margin:0;font-weight:400"><input type="radio" name="payment_method" value="nagad" {{ old('payment_method') === 'nagad' ? 'checked' : '' }}><span>Nagad advance</span></label>
    </div>
    <div id="adv" style="display:none">
        @if ($tenant->payment_instructions)<p class="muted" style="white-space:pre-line">{{ $tenant->payment_instructions }}</p>@endif
        <label for="trx">Transaction ID</label>
        <input id="trx" name="payment_reference" value="{{ old('payment_reference') }}">
    </div>
    @error('payment_reference')<div class="err">{{ $message }}</div>@enderror

    <label for="notes">Note (optional)</label>
    <input id="notes" name="notes" value="{{ old('notes') }}">

    <div class="card" style="background:#f8fafc;margin:16px 0 0">
        <div class="sum"><span>Product</span><span id="s-sub"></span></div>
        <div class="sum"><span>Delivery</span><span id="s-fee"></span></div>
        <div class="sum total"><span>Total</span><span id="s-tot"></span></div>
    </div>
    <button class="btn" type="submit">Confirm order</button>
</form>
<script>
(function(){var f=document.getElementById('f');function v(n){var e=f.querySelector('[name="'+n+'"]:checked')||f.querySelector('[name="'+n+'"][type=hidden]');return e}
function t(){var p=+(v('variant_id')||{dataset:{price:0}}).dataset.price,q=Math.max(1,+f.quantity.value||1),d=+(v('delivery_zone')||{dataset:{fee:0}}).dataset.fee;
document.getElementById('s-sub').textContent='৳'+(p*q).toLocaleString();document.getElementById('s-fee').textContent='৳'+d.toLocaleString();document.getElementById('s-tot').textContent='৳'+(p*q+d).toLocaleString();
document.getElementById('adv').style.display=(v('payment_method')||{}).value==='cod'?'none':'block'}
f.addEventListener('change',t);f.addEventListener('input',t);t()})();
</script>
@endsection
