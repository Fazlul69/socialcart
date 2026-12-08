<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;

class ShopController extends Controller
{
    public function edit(Request $request)
    {
        return Inertia::render('Settings/Shop', [
            'shop' => $request->user()->tenant->only(['name', 'slug', 'phone', 'address', 'city_name', 'inside_city_fee', 'outside_city_fee', 'payment_instructions']),
        ]);
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:80',
            'phone' => ['nullable', 'regex:/^01[3-9]\d{8}$/'],
            'address' => 'nullable|string|max:255',
            'city_name' => 'required|string|max:40',
            'inside_city_fee' => 'required|numeric|min:0',
            'outside_city_fee' => 'required|numeric|min:0',
            'payment_instructions' => 'nullable|string|max:1000',
        ]);
        $request->user()->tenant->update($data);

        return back()->with('success', 'Shop settings saved.');
    }
}
