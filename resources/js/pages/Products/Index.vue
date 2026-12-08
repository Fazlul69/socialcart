<script setup>
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { ref } from 'vue';
import AppLayout from '../../layouts/AppLayout.vue';
import Pagination from '../../components/Pagination.vue';
import { taka, can } from '../../lib/http';

const props = defineProps({ products: Object, filters: Object });
const page = usePage();
const q = ref(props.filters.q ?? '');
const copied = ref(null);

function search() {
    router.get('/products', { q: q.value || undefined }, { preserveState: true, replace: true });
}
async function copy(p) {
    await navigator.clipboard?.writeText(p.checkout_url);
    copied.value = p.id;
    setTimeout(() => (copied.value = null), 1500);
}
</script>

<template>
    <Head title="Products" />
    <AppLayout title="Products">
        <template #actions>
            <Link v-if="can(page, 'products.manage')" href="/products/create" class="btn-primary">+ Add product</Link>
        </template>

        <form class="mb-4" @submit.prevent="search"><input v-model="q" class="input max-w-sm" placeholder="Search products" /></form>

        <div v-if="!products.data.length" class="card text-center text-slate-500 py-10">
            No products yet. Add one to start taking orders and sharing checkout links.
        </div>

        <div class="grid gap-3 md:grid-cols-2">
            <div v-for="p in products.data" :key="p.id" :class="['card', !p.is_active && 'opacity-60']">
                <div class="flex items-start gap-2">
                    <div class="flex-1 min-w-0">
                        <div class="font-semibold truncate">{{ p.name }}</div>
                        <div class="text-sm text-slate-600">{{ taka(p.price) }}
                            <span v-if="p.cost_price !== null" class="text-slate-400">· cost {{ taka(p.cost_price) }}</span>
                            <span v-if="!p.is_active" class="text-red-600"> · hidden</span>
                        </div>
                    </div>
                    <Link v-if="can(page, 'products.manage')" :href="`/products/${p.id}/edit`" class="text-sm text-teal-700 font-medium">Edit</Link>
                </div>
                <div class="flex flex-wrap gap-1.5 mt-2">
                    <span v-for="v in p.variants" :key="v.id" :class="['text-xs rounded-full px-2 py-0.5 border', v.stock === 0 ? 'border-red-200 text-red-700 bg-red-50' : 'border-slate-200 text-slate-700']">
                        {{ v.label }} · {{ v.stock }}
                    </span>
                </div>
                <div class="mt-3 flex items-center gap-2">
                    <input :value="p.checkout_url" readonly class="input text-xs flex-1" @focus="$event.target.select()" />
                    <button class="btn-secondary !px-3" @click="copy(p)">{{ copied === p.id ? 'Copied' : 'Copy link' }}</button>
                </div>
            </div>
        </div>
        <Pagination :links="products.links" />
    </AppLayout>
</template>
