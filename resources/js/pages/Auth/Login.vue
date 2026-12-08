<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';
import Field from '../../components/Field.vue';

const form = useForm({ email: '', password: '', remember: true });
</script>

<template>
    <Head title="Sign in" />
    <div class="min-h-screen flex items-center justify-center p-4">
        <form class="card w-full max-w-sm space-y-4" @submit.prevent="form.post('/login')">
            <div>
                <div class="text-2xl font-bold text-teal-700">SocialCart</div>
                <p class="text-sm text-slate-500">Orders, couriers and stock for Facebook sellers.</p>
            </div>
            <Field label="Email" :error="form.errors.email"><input v-model="form.email" type="email" class="input" autocomplete="email" required /></Field>
            <Field label="Password" :error="form.errors.password"><input v-model="form.password" type="password" class="input" autocomplete="current-password" required /></Field>
            <label class="flex items-center gap-2 text-sm"><input v-model="form.remember" type="checkbox" /> Keep me signed in</label>
            <button class="btn-primary w-full" :disabled="form.processing">Sign in</button>
            <p class="text-sm text-center">New seller? <Link href="/register" class="text-teal-700 font-medium">Open a free shop</Link></p>
        </form>
    </div>
</template>
