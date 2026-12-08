<script setup>
import { Head, useForm } from '@inertiajs/vue3';
import AppLayout from '../../layouts/AppLayout.vue';
import OrderForm from '../../components/OrderForm.vue';

const props = defineProps({ variants: Array, fees: Object, city: String });

const form = useForm({
    customer_name: '', customer_phone: '', customer_address: '',
    delivery_zone: 'inside_city', delivery_fee: props.fees.inside_city, discount: 0, advance_paid: 0,
    payment_method: 'cod', payment_reference: '', notes: '', source: 'manual',
    items: [{ variant_id: '', quantity: 1, unit_price: null }],
    confirm: false, another: false,
});

function submit(confirm, another = false) {
    form.confirm = confirm;
    form.another = another;
    form.post('/orders', { onSuccess: () => another && form.reset() });
}
</script>

<template>
    <Head title="New order" />
    <AppLayout title="New order">
        <form @submit.prevent="submit(false)">
            <OrderForm :form="form" :variants="variants" :fees="fees" :city="city">
                <template #submit>
                    <div class="grid gap-2">
                        <button type="button" class="btn-primary !py-3" :disabled="form.processing" @click="submit(true)">Save &amp; confirm</button>
                        <button type="button" class="btn-secondary" :disabled="form.processing" @click="submit(true, true)">Confirm &amp; start another</button>
                        <button type="submit" class="btn-secondary" :disabled="form.processing">Save as New (confirm later)</button>
                    </div>
                </template>
            </OrderForm>
        </form>
    </AppLayout>
</template>
