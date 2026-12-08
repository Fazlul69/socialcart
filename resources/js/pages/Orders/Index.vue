<script setup>
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import AppLayout from '../../layouts/AppLayout.vue';
import Pagination from '../../components/Pagination.vue';
import StatusBadge from '../../components/StatusBadge.vue';
import { taka, can } from '../../lib/http';

const props = defineProps({ orders: Object, filters: Object, statuses: Array, couriers: Array });
const page = usePage();
const q = ref(props.filters.q ?? '');
const selected = ref([]);
const courier = ref(props.couriers.find((c) => c.is_default)?.id ?? props.couriers[0]?.id ?? null);
const busy = ref(false);

const allOnPage = computed(() => props.orders.data.length > 0 && props.orders.data.every((o) => selected.value.includes(o.id)));
function toggleAll() {
    selected.value = allOnPage.value ? [] : props.orders.data.map((o) => o.id);
}
function filter(extra) {
    router.get('/orders', { ...props.filters, q: q.value || undefined, ...extra }, { preserveState: true, replace: true });
}
function bulk(action) {
    if (!selected.value.length) return;
    busy.value = true;
    router.post('/orders/bulk', { ids: selected.value, action, courier_account_id: action === 'book' ? courier.value : null }, {
        preserveScroll: true,
        onFinish: () => (busy.value = false),
        onSuccess: () => { if (action !== 'book') selected.value = []; },
    });
}
function labels(size) {
    window.open(`/orders/labels?${selected.value.map((id) => `ids[]=${id}`).join('&')}&size=${size}`, '_blank');
}

// While parcels are being booked in the background, refresh every few seconds to show tracking IDs.
let timer;
watch(() => props.orders.data.some((o) => o.booking_state === 'queued'), (queued) => {
    clearInterval(timer);
    if (queued) timer = setInterval(() => router.reload({ only: ['orders'] }), 3000);
}, { immediate: true });
onBeforeUnmount(() => clearInterval(timer));

const tabs = [{ value: undefined, label: 'All' }, ...props.statuses];
</script>

<template>
    <Head title="Orders" />
    <AppLayout title="Orders">
        <template #actions>
            <Link v-if="can(page, 'orders.create')" href="/orders/create" class="btn-primary">+ New order</Link>
        </template>

        <div class="flex gap-1 overflow-x-auto pb-2 mb-3 -mx-1 px-1">
            <button v-for="t in tabs" :key="t.label" @click="filter({ status: t.value, page: undefined })"
                    :class="['whitespace-nowrap rounded-full px-3 py-1 text-sm border', (filters.status ?? undefined) === t.value ? 'bg-teal-700 text-white border-teal-700' : 'bg-white border-slate-200']">
                {{ t.label }}
            </button>
        </div>
        <form class="mb-3 flex gap-2" @submit.prevent="filter({ page: undefined })">
            <input v-model="q" class="input max-w-sm" placeholder="Search phone, name, order or consignment no." />
            <button class="btn-secondary">Search</button>
            <button v-if="filters.booking" type="button" class="btn-secondary" @click="filter({ booking: undefined })">Clear "failed bookings"</button>
        </form>

        <div v-if="selected.length" class="sticky top-14 z-10 card !p-3 mb-3 flex flex-wrap items-center gap-2 border-teal-300">
            <span class="text-sm font-semibold mr-2">{{ selected.length }} selected</span>
            <template v-if="can(page, 'orders.confirm')">
                <button class="btn-secondary !py-1" :disabled="busy" @click="bulk('confirmed')">Confirm</button>
                <button class="btn-secondary !py-1" :disabled="busy" @click="bulk('cancelled')">Cancel</button>
            </template>
            <template v-if="can(page, 'orders.fulfil')">
                <button class="btn-secondary !py-1" :disabled="busy" @click="bulk('packed')">Mark packed</button>
                <button class="btn-secondary !py-1" :disabled="busy" @click="bulk('handover')">Handed to courier</button>
            </template>
            <template v-if="can(page, 'labels.print')">
                <button class="btn-secondary !py-1" @click="labels('3x2')">Labels 3×2</button>
                <button class="btn-secondary !py-1" @click="labels('4x6')">Labels 4×6</button>
                <button class="btn-secondary !py-1" @click="labels('a4')">A4 slips</button>
            </template>
            <span v-if="can(page, 'orders.dispatch')" class="flex items-center gap-2 ml-auto">
                <select v-if="couriers.length" v-model="courier" class="input !py-1 !w-auto">
                    <option v-for="c in couriers" :key="c.id" :value="c.id">{{ c.label }}</option>
                </select>
                <button v-if="couriers.length" class="btn-primary !py-1" :disabled="busy || !courier" @click="bulk('book')">Book courier</button>
                <Link v-else-if="can(page, 'settings.manage')" href="/settings/couriers" class="text-sm text-teal-700">Connect a courier to book parcels</Link>
            </span>
        </div>

        <div class="card !p-0 overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-slate-50 text-left text-xs uppercase text-slate-500">
                    <tr>
                        <th class="p-3 w-8"><input type="checkbox" :checked="allOnPage" @change="toggleAll" /></th>
                        <th class="p-3">Order</th><th class="p-3">Customer</th><th class="p-3 hidden md:table-cell">Items</th>
                        <th class="p-3 text-right hidden sm:table-cell">COD</th><th class="p-3">Status</th><th class="p-3 hidden md:table-cell">Courier</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <tr v-for="o in orders.data" :key="o.id" :class="selected.includes(o.id) ? 'bg-teal-50/50' : ''">
                        <td class="p-3"><input v-model="selected" type="checkbox" :value="o.id" /></td>
                        <td class="p-3">
                            <Link :href="`/orders/${o.id}`" class="font-semibold text-teal-800 whitespace-nowrap">{{ o.number }}</Link>
                            <div class="text-xs text-slate-500 hidden sm:block">{{ o.created_at }} · {{ o.source }}</div>
                        </td>
                        <td class="p-3"><div>{{ o.customer_name }}</div><div class="text-xs text-slate-500">{{ o.customer_phone }}</div><div class="sm:hidden text-xs font-semibold">{{ taka(o.cod_amount) }}</div></td>
                        <td class="p-3 hidden md:table-cell text-slate-600 max-w-xs truncate">{{ o.items }}</td>
                        <td class="p-3 text-right font-medium hidden sm:table-cell">{{ taka(o.cod_amount) }}</td>
                        <td class="p-3"><StatusBadge :status="o.status" /></td>
                        <td class="p-3 hidden md:table-cell text-xs">
                            <template v-if="o.consignment_id">
                                <div class="capitalize">{{ o.courier }} · {{ o.tracking_code || o.consignment_id }}</div>
                                <div class="text-slate-500">{{ o.courier_status }}<span v-if="o.handed_over"> · handed over</span></div>
                            </template>
                            <span v-else-if="o.booking_state === 'queued'" class="text-amber-700">Booking…</span>
                            <span v-else-if="o.booking_state === 'failed'" class="text-red-700" :title="o.booking_error">Failed: {{ o.booking_error }}</span>
                        </td>
                    </tr>
                    <tr v-if="!orders.data.length"><td colspan="7" class="p-8 text-center text-slate-500">No orders here yet.</td></tr>
                </tbody>
            </table>
        </div>
        <Pagination :links="orders.links" />
    </AppLayout>
</template>
