<script setup>
import { Head, router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import AppLayout from '../../layouts/AppLayout.vue';
import Field from '../../components/Field.vue';

const props = defineProps({ accounts: Array, providers: Array });
const labels = { api_key: 'API key', secret_key: 'Secret key', client_id: 'Client ID', client_secret: 'Client secret', username: 'Merchant login email', password: 'Merchant password', store_id: 'Store ID' };
const form = useForm({ provider: props.providers[0].value, label: '', sandbox: false, credentials: {} });
const fields = computed(() => props.providers.find((p) => p.value === form.provider)?.fields ?? []);
const showSecret = ref({});

function add() {
    form.post('/settings/couriers', { preserveScroll: true, onSuccess: () => form.reset('credentials', 'label') });
}
function remove(a) {
    if (confirm(`Remove ${a.label || a.provider_label}? Booked parcels keep their tracking IDs.`)) router.delete(`/settings/couriers/${a.id}`, { preserveScroll: true });
}
</script>

<template>
    <Head title="Couriers" />
    <AppLayout title="Courier accounts">
        <div class="grid gap-4 lg:grid-cols-2">
            <div class="space-y-3">
                <div v-if="!accounts.length" class="card text-slate-500">No courier connected yet. Add your Steadfast or Pathao merchant API keys to book parcels in one click.</div>
                <div v-for="a in accounts" :key="a.id" class="card text-sm space-y-2">
                    <div class="flex items-center gap-2">
                        <b class="text-base">{{ a.label || a.provider_label }}</b>
                        <span v-if="a.is_default" class="text-xs rounded-full bg-teal-100 text-teal-800 px-2">Default</span>
                        <span v-if="a.sandbox" class="text-xs rounded-full bg-amber-100 text-amber-800 px-2">Sandbox</span>
                        <span class="ml-auto flex gap-2">
                            <button v-if="!a.is_default" class="text-teal-700" @click="router.post(`/settings/couriers/${a.id}/default`, {}, { preserveScroll: true })">Make default</button>
                            <button class="text-red-700" @click="remove(a)">Remove</button>
                        </span>
                    </div>
                    <div class="text-slate-500"><span v-for="(v, k) in a.masked" :key="k" class="mr-3">{{ labels[k] ?? k }}: {{ v }}</span></div>
                    <div class="rounded-lg bg-slate-50 p-2">
                        <div class="font-medium">Status webhook</div>
                        <div class="text-xs text-slate-500 mb-1">Paste these into the webhook settings of your {{ a.provider_label }} merchant panel, so orders update by themselves.</div>
                        <div class="text-xs break-all"><b>URL:</b> {{ a.webhook_url }}</div>
                        <div class="text-xs break-all">
                            <b>{{ a.provider === 'pathao' ? 'Secret' : 'Bearer token' }}:</b>
                            <template v-if="showSecret[a.id]">{{ a.webhook_secret }}</template>
                            <button v-else class="text-teal-700" @click="showSecret[a.id] = true">Show</button>
                        </div>
                    </div>
                </div>
            </div>

            <form class="card space-y-3 h-fit" @submit.prevent="add">
                <h2 class="font-semibold">Connect a courier</h2>
                <div class="flex gap-2">
                    <button v-for="p in providers" :key="p.value" type="button" @click="form.provider = p.value; form.credentials = {}"
                            :class="['flex-1 rounded-lg border px-3 py-2 text-sm', form.provider === p.value ? 'border-teal-600 bg-teal-50 font-semibold' : 'border-slate-300']">{{ p.label }}</button>
                </div>
                <Field label="Label (optional)" hint="Useful if you have more than one account."><input v-model="form.label" class="input" /></Field>
                <Field v-for="f in fields" :key="f" :label="labels[f] ?? f" :error="form.errors[`credentials.${f}`]">
                    <input v-model="form.credentials[f]" :type="['secret_key', 'client_secret', 'password'].includes(f) ? 'password' : 'text'" class="input" autocomplete="off" required />
                </Field>
                <label v-if="form.provider === 'pathao'" class="flex items-center gap-2 text-sm"><input v-model="form.sandbox" type="checkbox" /> Use Pathao sandbox (testing)</label>
                <p class="text-xs text-slate-500">Keys are encrypted before they are stored. Moderators and packing staff never see them.</p>
                <button class="btn-primary" :disabled="form.processing">Connect</button>
            </form>
        </div>
    </AppLayout>
</template>
