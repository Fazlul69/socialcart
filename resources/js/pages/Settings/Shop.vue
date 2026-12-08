<script setup>
import { Head, useForm } from '@inertiajs/vue3';
import AppLayout from '../../layouts/AppLayout.vue';
import Field from '../../components/Field.vue';

const props = defineProps({ shop: Object });
const form = useForm({ ...props.shop });
</script>

<template>
    <Head title="Shop settings" />
    <AppLayout title="Shop settings">
        <form class="card max-w-2xl grid gap-4 md:grid-cols-2" @submit.prevent="form.put('/settings/shop', { preserveScroll: true })">
            <Field class="md:col-span-2" label="Shop name" :error="form.errors.name"><input v-model="form.name" class="input" required /></Field>
            <Field label="Shop phone (printed on labels)" :error="form.errors.phone"><input v-model="form.phone" class="input" placeholder="01XXXXXXXXX" /></Field>
            <Field label="Your city" hint="Orders to this city use the inside-city fee." :error="form.errors.city_name"><input v-model="form.city_name" class="input" required /></Field>
            <Field label="Inside city delivery fee (৳)" :error="form.errors.inside_city_fee"><input v-model="form.inside_city_fee" type="number" min="0" class="input" /></Field>
            <Field label="Outside city delivery fee (৳)" :error="form.errors.outside_city_fee"><input v-model="form.outside_city_fee" type="number" min="0" class="input" /></Field>
            <Field class="md:col-span-2" label="Pickup address" :error="form.errors.address"><input v-model="form.address" class="input" /></Field>
            <Field class="md:col-span-2" label="bKash / Nagad instructions" hint="Shown on checkout links when the buyer chooses advance payment." :error="form.errors.payment_instructions">
                <textarea v-model="form.payment_instructions" rows="3" class="input" placeholder="Send Money to bKash 01XXXXXXXXX (Personal), then enter the TrxID." />
            </Field>
            <div class="md:col-span-2 text-sm text-slate-500">Checkout links look like <code>/s/{{ shop.slug }}/product-name</code>.</div>
            <div><button class="btn-primary" :disabled="form.processing">Save</button></div>
        </form>
    </AppLayout>
</template>
