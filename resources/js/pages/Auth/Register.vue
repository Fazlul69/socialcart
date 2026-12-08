<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';
import Field from '../../components/Field.vue';

const form = useForm({ shop_name: '', name: '', email: '', phone: '', password: '', password_confirmation: '' });
</script>

<template>
    <Head title="Open your shop" />
    <div class="min-h-screen flex items-center justify-center p-4">
        <form class="card w-full max-w-md space-y-4" @submit.prevent="form.post('/register')">
            <div>
                <div class="text-2xl font-bold text-teal-700">Open your free shop</div>
                <p class="text-sm text-slate-500">Unlimited orders, pages, courier bookings and staff. No card needed.</p>
            </div>
            <Field label="Shop or Page name" :error="form.errors.shop_name"><input v-model="form.shop_name" class="input" required /></Field>
            <Field label="Your name" :error="form.errors.name"><input v-model="form.name" class="input" autocomplete="name" required /></Field>
            <Field label="Email" :error="form.errors.email"><input v-model="form.email" type="email" class="input" autocomplete="email" required /></Field>
            <Field label="Mobile (optional)" :error="form.errors.phone"><input v-model="form.phone" class="input" inputmode="tel" placeholder="01XXXXXXXXX" /></Field>
            <div class="grid grid-cols-2 gap-3">
                <Field label="Password" :error="form.errors.password"><input v-model="form.password" type="password" class="input" autocomplete="new-password" required /></Field>
                <Field label="Repeat password"><input v-model="form.password_confirmation" type="password" class="input" autocomplete="new-password" required /></Field>
            </div>
            <button class="btn-primary w-full" :disabled="form.processing">Create shop</button>
            <p class="text-sm text-center">Already have a shop? <Link href="/login" class="text-teal-700 font-medium">Sign in</Link></p>
        </form>
    </div>
</template>
