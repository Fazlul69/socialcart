<script setup>
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { ref } from 'vue';
import AppLayout from '../../layouts/AppLayout.vue';
import OrderForm from '../../components/OrderForm.vue';
import StatusBadge from '../../components/StatusBadge.vue';
import RiskBadge from '../../components/RiskBadge.vue';
import { taka, can } from '../../lib/http';

const props = defineProps({ order: Object, risk: Object, variants: Array, fees: Object, city: String });
const page = usePage();
const editing = ref(false);
const note = ref('');
const copied = ref(false);

const form = useForm({
    customer_name: props.order.customer_name, customer_phone: props.order.customer_phone, customer_address: props.order.customer_address,
    delivery_zone: props.order.delivery_zone, delivery_fee: props.order.delivery_fee, discount: props.order.discount,
    advance_paid: props.order.advance_paid, payment_method: props.order.payment_method, payment_reference: props.order.payment_reference ?? '',
    notes: props.order.notes ?? '', items: props.order.items.map((i) => ({ variant_id: i.variant_id, quantity: i.quantity, unit_price: i.unit_price })),
});

function move(status) {
    router.post(`/orders/${props.order.id}/status`, { status, note: note.value || null }, { preserveScroll: true, onSuccess: () => (note.value = '') });
}
function save() {
    form.put(`/orders/${props.order.id}`, { preserveScroll: true, onSuccess: () => (editing.value = false) });
}
async function copyTracking() {
    await navigator.clipboard?.writeText(props.order.tracking_url);
    copied.value = true;
    setTimeout(() => (copied.value = false), 1500);
}
</script>

<template>
    <Head :title="order.number" />
    <AppLayout :title="`Order ${order.number}`">
        <template #actions>
            <a v-if="can(page, 'labels.print')" :href="`/orders/labels?ids[]=${order.id}&size=4x6`" target="_blank" class="btn-secondary">Print label</a>
            <button v-if="can(page, 'orders.update') && !editing" class="btn-secondary" @click="editing = true">Edit</button>
        </template>

        <form v-if="editing" @submit.prevent="save">
            <OrderForm :form="form" :variants="variants" :fees="fees" :city="city" :show-paste="false" :lock-items="order.stock_deducted">
                <template #submit>
                    <div class="flex gap-2"><button class="btn-primary flex-1" :disabled="form.processing">Save changes</button><button type="button" class="btn-secondary" @click="editing = false">Cancel</button></div>
                </template>
            </OrderForm>
        </form>

        <div v-else class="grid gap-4 lg:grid-cols-3">
            <div class="lg:col-span-2 space-y-4">
                <div class="card">
                    <div class="flex items-center gap-2 mb-3"><StatusBadge :status="order.status" /><span class="text-xs text-slate-500">{{ order.created_at }} · via {{ order.source }}</span></div>
                    <div class="font-semibold">{{ order.customer_name }} · <a :href="`tel:${order.customer_phone}`" class="text-teal-700">{{ order.customer_phone }}</a></div>
                    <div class="text-sm text-slate-700 mt-1 whitespace-pre-line">{{ order.customer_address }}</div>
                    <div class="mt-3"><RiskBadge :risk="risk" /></div>
                    <div v-if="order.notes" class="mt-3 text-sm bg-amber-50 border border-amber-200 rounded-lg p-2 whitespace-pre-line">{{ order.notes }}</div>
                </div>

                <div class="card">
                    <table class="w-full text-sm">
                        <tr v-for="(i, idx) in order.items" :key="idx" class="border-b border-slate-100">
                            <td class="py-2">{{ i.name }}</td><td class="py-2 text-right">× {{ i.quantity }}</td><td class="py-2 text-right w-28">{{ taka(i.unit_price * i.quantity) }}</td>
                        </tr>
                        <tr><td class="pt-2" colspan="2">Delivery ({{ order.delivery_zone.replace('_', ' ') }})</td><td class="pt-2 text-right">{{ taka(order.delivery_fee) }}</td></tr>
                        <tr v-if="Number(order.discount)"><td colspan="2">Discount</td><td class="text-right">−{{ taka(order.discount) }}</td></tr>
                        <tr v-if="Number(order.advance_paid)"><td colspan="2">Advance ({{ order.payment_method }} {{ order.payment_reference }})</td><td class="text-right">−{{ taka(order.advance_paid) }}</td></tr>
                        <tr class="font-bold"><td colspan="2" class="pt-2">Collect on delivery</td><td class="pt-2 text-right">{{ taka(order.cod_amount) }}</td></tr>
                    </table>
                </div>

                <div class="card">
                    <h2 class="font-semibold mb-2">History</h2>
                    <ol class="text-sm space-y-2">
                        <li v-for="(l, i) in order.logs" :key="i" class="flex gap-2">
                            <span class="text-slate-400 w-36 shrink-0">{{ l.at }}</span>
                            <span><b class="capitalize">{{ l.to }}</b> <span class="text-slate-500">by {{ l.by }}</span><span v-if="l.note"> · {{ l.note }}</span></span>
                        </li>
                    </ol>
                </div>
            </div>

            <div class="space-y-4">
                <div v-if="order.next.length" class="card">
                    <h2 class="font-semibold mb-2">Move order</h2>
                    <input v-model="note" class="input mb-2" placeholder="Note (optional)" />
                    <div class="flex flex-wrap gap-2">
                        <button v-for="s in order.next" :key="s.value" :class="['cancelled', 'returned'].includes(s.value) ? 'btn-danger' : 'btn-secondary'" @click="move(s.value)">{{ s.label }}</button>
                    </div>
                </div>

                <div class="card text-sm space-y-1">
                    <h2 class="font-semibold mb-1">Courier</h2>
                    <template v-if="order.consignment_id">
                        <div class="capitalize">{{ order.courier }}</div>
                        <div>Consignment <b>{{ order.consignment_id }}</b></div>
                        <div v-if="order.tracking_code">Tracking <b>{{ order.tracking_code }}</b></div>
                        <div>Courier status: {{ order.courier_status || '—' }}</div>
                    </template>
                    <div v-else-if="order.booking_state === 'failed'" class="text-red-700">Booking failed: {{ order.booking_error }}</div>
                    <div v-else class="text-slate-500">Not booked yet. Select it on the Orders page and press "Book courier".</div>
                </div>

                <div class="card text-sm">
                    <h2 class="font-semibold mb-1">Buyer tracking link</h2>
                    <p class="text-slate-500 mb-2">Send this to the buyer in Messenger.</p>
                    <div class="flex gap-2"><input :value="order.tracking_url" readonly class="input text-xs" /><button class="btn-secondary !px-3" @click="copyTracking">{{ copied ? 'Copied' : 'Copy' }}</button></div>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
