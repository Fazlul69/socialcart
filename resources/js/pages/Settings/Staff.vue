<script setup>
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import AppLayout from '../../layouts/AppLayout.vue';
import Field from '../../components/Field.vue';

const props = defineProps({ staff: Array, roles: Array });
const page = usePage();
const form = useForm({ name: '', email: '', phone: '', role: 'moderator', password: '' });
const help = {
    moderator: 'Takes orders from chats and comments, confirms addresses. Cannot see costs, profit or courier settings.',
    packer: 'Sees the fulfilment queue, prints labels, books couriers and marks parcels handed over.',
    owner: 'Full control, including courier keys and finances.',
};
function remove(u) {
    if (confirm(`Remove ${u.name}? They will no longer be able to sign in.`)) router.delete(`/settings/staff/${u.id}`, { preserveScroll: true });
}
</script>

<template>
    <Head title="Staff" />
    <AppLayout title="Staff">
        <div class="grid gap-4 lg:grid-cols-2">
            <div class="card !p-0">
                <ul class="divide-y divide-slate-100">
                    <li v-for="u in staff" :key="u.id" class="p-3 flex items-center gap-3 text-sm">
                        <div class="flex-1"><div class="font-medium">{{ u.name }}</div><div class="text-slate-500">{{ u.email }} · {{ u.role_label }}</div></div>
                        <button v-if="u.id !== page.props.auth.user.id" class="text-red-700" @click="remove(u)">Remove</button>
                    </li>
                </ul>
            </div>
            <form class="card space-y-3" @submit.prevent="form.post('/settings/staff', { preserveScroll: true, onSuccess: () => form.reset() })">
                <h2 class="font-semibold">Add a staff member</h2>
                <Field label="Name" :error="form.errors.name"><input v-model="form.name" class="input" required /></Field>
                <Field label="Email (used to sign in)" :error="form.errors.email"><input v-model="form.email" type="email" class="input" required /></Field>
                <Field label="Mobile (optional)" :error="form.errors.phone"><input v-model="form.phone" class="input" /></Field>
                <Field label="Role" :hint="help[form.role]" :error="form.errors.role">
                    <select v-model="form.role" class="input"><option v-for="r in roles" :key="r.value" :value="r.value">{{ r.label }}</option></select>
                </Field>
                <Field label="Temporary password" :error="form.errors.password"><input v-model="form.password" type="text" class="input" required /></Field>
                <button class="btn-primary" :disabled="form.processing">Add staff</button>
            </form>
        </div>
    </AppLayout>
</template>
