<script setup>
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import AppLayout from '../../layouts/AppLayout.vue';
import Field from '../../components/Field.vue';

const props = defineProps({ product: Object });
const editing = !!props.product;
const blankVariant = () => ({ id: null, sku: '', size: '', color: '', price: null, cost_price: null, stock: 0 });

const form = useForm({
    name: props.product?.name ?? '',
    description: props.product?.description ?? '',
    price: props.product?.price ?? '',
    cost_price: props.product?.cost_price ?? '',
    is_active: props.product?.is_active ?? true,
    variants: props.product?.variants?.map((v) => ({ ...v })) ?? [blankVariant()],
});

function addVariant() {
    const last = form.variants[form.variants.length - 1];
    form.variants.push({ ...blankVariant(), color: last?.color ?? '' });
}
function autoSku(v, i) {
    if (v.sku) return;
    const base = (form.name || 'ITEM').replace(/[^A-Za-z0-9]+/g, '').slice(0, 6).toUpperCase();
    v.sku = [base, v.size, v.color].filter(Boolean).join('-').toUpperCase() || `${base}-${i + 1}`;
}
function submit() {
    editing ? form.put(`/products/${props.product.id}`) : form.post('/products');
}
function hide() {
    if (confirm('Hide this product from checkout links?')) router.delete(`/products/${props.product.id}`);
}
</script>

<template>
    <Head :title="editing ? 'Edit product' : 'Add product'" />
    <AppLayout :title="editing ? product.name : 'Add product'">
        <form class="space-y-4 max-w-3xl" @submit.prevent="submit">
            <div class="card grid gap-4 md:grid-cols-2">
                <Field class="md:col-span-2" label="Product name" :error="form.errors.name"><input v-model="form.name" class="input" required /></Field>
                <Field label="Selling price (৳)" :error="form.errors.price"><input v-model="form.price" type="number" step="0.01" min="0" class="input" required /></Field>
                <Field label="Purchase cost (৳)" hint="Only the shop owner sees this." :error="form.errors.cost_price"><input v-model="form.cost_price" type="number" step="0.01" min="0" class="input" /></Field>
                <Field class="md:col-span-2" label="Description (shown on the checkout link)" :error="form.errors.description"><textarea v-model="form.description" rows="3" class="input" /></Field>
                <label class="flex items-center gap-2 text-sm"><input v-model="form.is_active" type="checkbox" /> Available for orders</label>
            </div>

            <div class="card">
                <div class="flex items-center mb-3">
                    <h2 class="font-semibold flex-1">Variants and stock</h2>
                    <button type="button" class="btn-secondary !py-1" @click="addVariant">+ Variant</button>
                </div>
                <p v-if="form.errors.variants" class="text-xs text-red-600 mb-2">{{ form.errors.variants }}</p>
                <div class="space-y-3">
                    <div v-for="(v, i) in form.variants" :key="i" class="grid grid-cols-2 md:grid-cols-7 gap-2 items-end border-b border-slate-100 pb-3">
                        <Field label="Size"><input v-model="v.size" class="input" placeholder="M" /></Field>
                        <Field label="Color"><input v-model="v.color" class="input" placeholder="Black" /></Field>
                        <Field class="col-span-2" label="SKU" :error="form.errors[`variants.${i}.sku`]"><input v-model="v.sku" class="input" required @focus="autoSku(v, i)" /></Field>
                        <Field label="Stock" :error="form.errors[`variants.${i}.stock`]"><input v-model="v.stock" type="number" min="0" class="input" required /></Field>
                        <Field label="Price" hint="blank = product price"><input v-model="v.price" type="number" step="0.01" min="0" class="input" /></Field>
                        <button v-if="form.variants.length > 1" type="button" class="btn-danger !px-3" @click="form.variants.splice(i, 1)">Remove</button>
                    </div>
                </div>
            </div>

            <div class="flex gap-2">
                <button class="btn-primary" :disabled="form.processing">{{ editing ? 'Save product' : 'Add product' }}</button>
                <Link href="/products" class="btn-secondary">Cancel</Link>
                <button v-if="editing && product.is_active" type="button" class="btn-danger ml-auto" @click="hide">Hide product</button>
            </div>
        </form>
    </AppLayout>
</template>
