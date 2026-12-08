<script setup>
import { computed, ref, watch } from 'vue';
import Field from './Field.vue';
import RiskBadge from './RiskBadge.vue';
import { getJson, postJson, taka } from '../lib/http';

const props = defineProps({ form: Object, variants: Array, fees: Object, city: String, showPaste: { type: Boolean, default: true }, lockItems: Boolean });
const form = props.form;

// FR-1.1 Smart Paste-to-Order
const pasted = ref('');
const parsing = ref(false);
const parseNote = ref('');
const risk = ref(null);

async function parse() {
    if (!pasted.value.trim()) return;
    parsing.value = true;
    parseNote.value = '';
    try {
        const { parsed, risk: r } = await postJson('/orders/parse', { text: pasted.value });
        if (parsed.name) form.customer_name = parsed.name;
        if (parsed.phone) form.customer_phone = parsed.phone;
        if (parsed.address) form.customer_address = parsed.address;
        if (parsed.zone) setZone(parsed.zone);
        const extra = [parsed.notes, parsed.alt_phone ? `Alt phone: ${parsed.alt_phone}` : null].filter(Boolean).join('\n');
        if (extra) form.notes = form.notes ? `${form.notes}\n${extra}` : extra;
        if (parsed.quantity && form.items.length === 1) form.items[0].quantity = parsed.quantity;
        form.source = 'paste';
        risk.value = r;
        const missing = ['name', 'phone', 'address'].filter((k) => !parsed[k]);
        parseNote.value = missing.length ? `Filled what I could. Please add: ${missing.join(', ')}.` : 'Filled in. Check the details and pick the product.';
    } catch (e) {
        parseNote.value = 'Could not read that text. Please fill the form by hand.';
    } finally {
        parsing.value = false;
    }
}

let riskTimer;
watch(() => form.customer_phone, (phone) => {
    clearTimeout(riskTimer);
    const digits = (phone || '').replace(/\D/g, '');
    if (digits.length < 11) { risk.value = null; return; }
    riskTimer = setTimeout(async () => {
        try { risk.value = await getJson(`/orders/risk?phone=${encodeURIComponent(phone)}`); } catch { /* ignore */ }
    }, 350);
}, { immediate: true });

function setZone(zone) {
    form.delivery_zone = zone;
    form.delivery_fee = props.fees[zone];
}

const variantMap = computed(() => Object.fromEntries(props.variants.map((v) => [v.id, v])));
function addItem() { form.items.push({ variant_id: '', quantity: 1, unit_price: null }); }
function onVariant(item) {
    const v = variantMap.value[item.variant_id];
    if (v) item.unit_price = v.price;
}
const subtotal = computed(() => form.items.reduce((s, i) => s + (Number(i.unit_price ?? variantMap.value[i.variant_id]?.price ?? 0) * Number(i.quantity || 0)), 0));
const cod = computed(() => Math.max(0, subtotal.value + Number(form.delivery_fee || 0) - Number(form.discount || 0) - Number(form.advance_paid || 0)));
</script>

<template>
    <div class="grid gap-4 lg:grid-cols-5">
        <div class="lg:col-span-3 space-y-4">
            <div v-if="showPaste" class="card border-teal-200 bg-teal-50/40">
                <Field label="Paste the chat or comment" hint="Copy the buyer's message from Messenger, Marketplace or a Group comment. Name, phone and address are filled in for you.">
                    <textarea v-model="pasted" rows="4" class="input" placeholder="Name: Rahim&#10;01712345678&#10;House 12, Road 5, Mirpur 10, Dhaka&#10;Size L, 2 pcs" />
                </Field>
                <div class="flex items-center gap-3 mt-2">
                    <button type="button" class="btn-primary" :disabled="parsing || !pasted.trim()" @click="parse">{{ parsing ? 'Reading…' : 'Fill from text' }}</button>
                    <span class="text-sm text-slate-600">{{ parseNote }}</span>
                </div>
            </div>

            <div class="card grid gap-4 md:grid-cols-2">
                <Field label="Customer name" :error="form.errors.customer_name"><input v-model="form.customer_name" class="input" required /></Field>
                <Field label="Mobile number" :error="form.errors.customer_phone"><input v-model="form.customer_phone" class="input" inputmode="tel" placeholder="01XXXXXXXXX" required /></Field>
                <div class="md:col-span-2"><RiskBadge :risk="risk" /></div>
                <Field class="md:col-span-2" label="Delivery address" :error="form.errors.customer_address"><textarea v-model="form.customer_address" rows="2" class="input" required /></Field>
                <div class="md:col-span-2 flex gap-2">
                    <button v-for="z in ['inside_city', 'outside_city']" :key="z" type="button" @click="setZone(z)"
                            :class="['flex-1 rounded-lg border px-3 py-2 text-sm', form.delivery_zone === z ? 'border-teal-600 bg-teal-50 font-semibold text-teal-800' : 'border-slate-300']">
                        {{ z === 'inside_city' ? 'Inside' : 'Outside' }} {{ city }} · {{ taka(fees[z]) }}
                    </button>
                </div>
            </div>

            <div class="card">
                <div class="flex items-center mb-2">
                    <h2 class="font-semibold flex-1">Products</h2>
                    <button v-if="!lockItems" type="button" class="btn-secondary !py-1" @click="addItem">+ Item</button>
                </div>
                <p v-if="lockItems" class="text-xs text-slate-500 mb-2">Stock is already reserved for this order, so items are locked. Cancel the order to change them.</p>
                <p v-if="form.errors.items" class="text-xs text-red-600">{{ form.errors.items }}</p>
                <div v-for="(item, i) in form.items" :key="i" class="grid grid-cols-12 gap-2 items-end mb-2">
                    <Field class="col-span-12 md:col-span-6" label="Product" :error="form.errors[`items.${i}.variant_id`]">
                        <select v-model="item.variant_id" class="input" :disabled="lockItems" required @change="onVariant(item)">
                            <option value="" disabled>Choose…</option>
                            <option v-for="v in variants" :key="v.id" :value="v.id" :disabled="v.stock < 1 && v.id !== item.variant_id">{{ v.name }} — {{ v.stock }} in stock</option>
                        </select>
                    </Field>
                    <Field class="col-span-4 md:col-span-2" label="Qty"><input v-model="item.quantity" type="number" min="1" class="input" :disabled="lockItems" /></Field>
                    <Field class="col-span-6 md:col-span-3" label="Unit price"><input v-model="item.unit_price" type="number" min="0" step="0.01" class="input" :disabled="lockItems" /></Field>
                    <button v-if="form.items.length > 1 && !lockItems" type="button" class="col-span-2 md:col-span-1 text-red-600 pb-2" @click="form.items.splice(i, 1)">✕</button>
                </div>
            </div>
        </div>

        <div class="lg:col-span-2 space-y-4">
            <div class="card grid gap-3 grid-cols-2">
                <Field label="Delivery fee"><input v-model="form.delivery_fee" type="number" min="0" class="input" /></Field>
                <Field label="Discount"><input v-model="form.discount" type="number" min="0" class="input" /></Field>
                <Field label="Payment">
                    <select v-model="form.payment_method" class="input">
                        <option value="cod">Cash on delivery</option><option value="bkash">bKash advance</option><option value="nagad">Nagad advance</option>
                    </select>
                </Field>
                <Field label="Advance paid"><input v-model="form.advance_paid" type="number" min="0" class="input" /></Field>
                <Field v-if="form.payment_method !== 'cod'" class="col-span-2" label="Transaction ID"><input v-model="form.payment_reference" class="input" /></Field>
                <Field class="col-span-2" label="Notes"><textarea v-model="form.notes" rows="3" class="input" /></Field>
            </div>
            <div class="card text-sm space-y-1">
                <div class="flex justify-between"><span>Products</span><span>{{ taka(subtotal) }}</span></div>
                <div class="flex justify-between"><span>Delivery</span><span>{{ taka(form.delivery_fee) }}</span></div>
                <div v-if="Number(form.discount)" class="flex justify-between"><span>Discount</span><span>−{{ taka(form.discount) }}</span></div>
                <div v-if="Number(form.advance_paid)" class="flex justify-between"><span>Advance</span><span>−{{ taka(form.advance_paid) }}</span></div>
                <div class="flex justify-between font-bold text-base border-t border-dashed pt-2"><span>Collect (COD)</span><span>{{ taka(cod) }}</span></div>
            </div>
            <slot name="submit" />
        </div>
    </div>
</template>
