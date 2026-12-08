<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class ProductController extends Controller
{
    public function index(Request $request)
    {
        $showCost = $request->user()->canDo('finance.view');
        $tenant = $request->user()->tenant;

        $products = Product::with('variants')
            ->when($request->input('q'), fn ($q, $term) => $q->where('name', 'like', "%{$term}%"))
            ->latest()->paginate(25)->withQueryString()
            ->through(fn (Product $p) => [
                'id' => $p->id,
                'name' => $p->name,
                'price' => $p->price,
                'cost_price' => $showCost ? $p->cost_price : null,
                'is_active' => $p->is_active,
                'stock' => $p->totalStock(),
                'checkout_url' => route('checkout.show', [$tenant->slug, $p->slug]),
                'variants' => $p->variants->map(fn ($v) => ['id' => $v->id, 'sku' => $v->sku, 'label' => $v->label(), 'stock' => $v->stock]),
            ]);

        return Inertia::render('Products/Index', ['products' => $products, 'filters' => $request->only('q')]);
    }

    public function create()
    {
        return Inertia::render('Products/Form', ['product' => null]);
    }

    public function edit(Product $product)
    {
        $product->load('variants');

        return Inertia::render('Products/Form', ['product' => $product]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);

        $product = DB::transaction(function () use ($data) {
            $product = Product::create([...collect($data)->except('variants')->all(), 'slug' => $this->uniqueSlug($data['name'])]);
            $this->syncVariants($product, $data['variants']);

            return $product;
        });

        return redirect()->route('products.index')->with('success', "{$product->name} added.");
    }

    public function update(Request $request, Product $product)
    {
        $data = $this->validated($request, $product);

        DB::transaction(function () use ($product, $data) {
            $product->update(collect($data)->except('variants')->all());
            $this->syncVariants($product, $data['variants']);
        });

        return redirect()->route('products.index')->with('success', "{$product->name} saved.");
    }

    public function destroy(Product $product)
    {
        $product->update(['is_active' => false]);

        return back()->with('success', "{$product->name} is hidden from checkout. Past orders keep it.");
    }

    private function validated(Request $request, ?Product $product = null): array
    {
        $tenantId = $request->user()->tenant_id;
        $variantIds = collect($request->input('variants', []))->pluck('id')->filter();

        return $request->validate([
            'name' => 'required|string|max:120',
            'description' => 'nullable|string|max:2000',
            'price' => 'required|numeric|min:0',
            'cost_price' => 'nullable|numeric|min:0',
            'is_active' => 'boolean',
            'variants' => 'required|array|min:1',
            'variants.*.id' => ['nullable', 'integer', Rule::exists('product_variants', 'id')->where('tenant_id', $tenantId)->where('product_id', $product?->id ?? 0)],
            'variants.*.sku' => ['required', 'string', 'max:60', 'distinct'],
            'variants.*.size' => 'nullable|string|max:30',
            'variants.*.color' => 'nullable|string|max:30',
            'variants.*.price' => 'nullable|numeric|min:0',
            'variants.*.cost_price' => 'nullable|numeric|min:0',
            'variants.*.stock' => 'required|integer|min:0',
        ]) + ['cost_price' => 0];
    }

    private function syncVariants(Product $product, array $variants): void
    {
        $keep = [];
        foreach ($variants as $v) {
            $attrs = collect($v)->only(['sku', 'size', 'color', 'price', 'cost_price', 'stock'])->all();
            $clash = ProductVariant::where('sku', $attrs['sku'])->when($v['id'] ?? null, fn ($q, $id) => $q->whereKeyNot($id))->exists();
            abort_if($clash, 422, "SKU {$attrs['sku']} is already used by another product.");

            $variant = ! empty($v['id'])
                ? tap($product->variants()->findOrFail($v['id']))->update($attrs)
                : $product->variants()->create([...$attrs, 'tenant_id' => $product->tenant_id]);
            $keep[] = $variant->id;
        }
        // Variants removed from the form are deleted only if no order used them.
        $product->variants()->whereNotIn('id', $keep)->whereDoesntHave('orderItems')->delete();
    }

    private function uniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'item';
        $slug = $base;
        $i = 1;
        while (Product::where('slug', $slug)->exists()) {
            $slug = $base.'-'.(++$i);
        }

        return $slug;
    }
}
