<?php

namespace Database\Seeders;

use App\Enums\OrderStatus;
use App\Enums\Role;
use App\Models\Plan;
use App\Models\Product;
use App\Models\Tenant;
use App\Models\User;
use App\Services\OrderService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // FR-7.1: the one plan at launch. Every limit null = unlimited.
        Plan::updateOrCreate(['slug' => Plan::FREE_UNLIMITED], ['name' => 'Free Unlimited', 'is_default' => true]);

        if (! app()->environment('local')) {
            return;
        }

        // Demo shop for local development: owner@demo.test / password
        $tenant = Tenant::firstOrCreate(['slug' => 'demo-fashion'], [
            'plan_id' => Plan::default()->id, 'name' => 'Demo Fashion House', 'phone' => '01711000000',
            'payment_instructions' => "bKash Send Money: 01711000000 (Personal)\nThen enter your TrxID below.",
        ]);
        app(TenantContext::class)->set($tenant);

        foreach ([['owner@demo.test', Role::Owner], ['moderator@demo.test', Role::Moderator], ['packer@demo.test', Role::Packer]] as [$email, $role]) {
            User::firstOrCreate(['email' => $email], ['tenant_id' => $tenant->id, 'name' => ucfirst($role->value).' Demo', 'password' => 'password', 'role' => $role]);
        }

        if (Product::exists()) {
            return;
        }

        $catalog = [
            ['Cotton Panjabi', 1450, 820, [['M', 'White', 12], ['L', 'White', 8], ['XL', 'White', 3]]],
            ['Printed Three-Piece', 2200, 1350, [[null, 'Maroon', 6], [null, 'Navy', 2]]],
            ['Kids Frock', 890, 480, [['2-3Y', 'Pink', 10], ['4-5Y', 'Pink', 0]]],
        ];
        $variants = [];
        foreach ($catalog as [$name, $price, $cost, $vs]) {
            $product = Product::create(['name' => $name, 'slug' => \Str::slug($name), 'price' => $price, 'cost_price' => $cost, 'description' => 'Comfortable everyday wear.']);
            foreach ($vs as $i => [$size, $color, $stock]) {
                $variants[] = $product->variants()->create(['tenant_id' => $tenant->id, 'sku' => strtoupper(substr(\Str::slug($name, ''), 0, 5)).'-'.($size ?? $color).'-'.$i, 'size' => $size, 'color' => $color, 'stock' => $stock]);
            }
        }

        $orders = app(OrderService::class);
        $buyers = [
            ['Rahim Uddin', '01712345678', 'House 12, Road 5, Mirpur 10, Dhaka', 'inside_city', OrderStatus::New],
            ['Sadia Islam', '01912345678', 'Flat 4B, Road 2, Dhanmondi, Dhaka', 'inside_city', OrderStatus::Confirmed],
            ['Karim Mia', '01812345678', 'Chawkbazar, Chattogram', 'outside_city', OrderStatus::Confirmed],
            ['Nusrat Jahan', '01612345678', 'Zindabazar, Sylhet', 'outside_city', OrderStatus::Delivered],
            ['Tanvir Ahmed', '01512345678', 'Sector 7, Uttara, Dhaka', 'inside_city', OrderStatus::Returned],
        ];
        foreach ($buyers as $i => [$name, $phone, $address, $zone, $status]) {
            $order = $orders->create($tenant, [
                'customer_name' => $name, 'customer_phone' => $phone, 'customer_address' => $address, 'delivery_zone' => $zone,
                'source' => $i % 2 ? 'paste' : 'checkout',
                'items' => [['variant_id' => $variants[$i % 3]->id, 'quantity' => 1 + $i % 2]],
            ]);
            if ($status !== OrderStatus::New) {
                $orders->transition($order, $status, force: true);
            }
        }
    }
}
