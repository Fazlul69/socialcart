<script setup>
import { Head, Link, usePage } from '@inertiajs/vue3';
import AppLayout from '../layouts/AppLayout.vue';
import { taka, can } from '../lib/http';

const props = defineProps({ counts: Object, today: Object, codInTransit: Number, lowStock: Array, failedBookings: Number });
const page = usePage();
const pipeline = ['new', 'confirmed', 'packed', 'dispatched', 'delivered', 'hold', 'returned'];
</script>

<template>
    <Head title="Dashboard" />
    <AppLayout title="Dashboard">
        <template #actions>
            <Link v-if="can(page, 'orders.create')" href="/orders/create" class="btn-primary">+ New order</Link>
        </template>

        <div class="grid grid-cols-2 md:grid-cols-4 gap-3 mb-6">
            <div class="card"><div class="text-xs text-slate-500">Orders today</div><div class="text-2xl font-bold">{{ today.orders }}</div></div>
            <div class="card"><div class="text-xs text-slate-500">Today's order value</div><div class="text-2xl font-bold">{{ taka(today.value) }}</div></div>
            <div v-if="codInTransit !== null" class="card"><div class="text-xs text-slate-500">COD with couriers</div><div class="text-2xl font-bold">{{ taka(codInTransit) }}</div></div>
            <Link v-if="failedBookings" href="/orders?booking=failed" class="card border-red-200 bg-red-50"><div class="text-xs text-red-700">Failed bookings</div><div class="text-2xl font-bold text-red-700">{{ failedBookings }}</div></Link>
        </div>

        <h2 class="font-semibold mb-2">Order pipeline</h2>
        <div class="grid grid-cols-3 md:grid-cols-7 gap-2 mb-6">
            <Link v-for="s in pipeline" :key="s" :href="`/orders?status=${s}`" class="card text-center hover:border-teal-400 !p-3">
                <div class="text-2xl font-bold">{{ counts[s] }}</div>
                <div class="text-xs capitalize text-slate-500">{{ s }}</div>
            </Link>
        </div>

        <div v-if="lowStock.length" class="card">
            <h2 class="font-semibold mb-2">Running low</h2>
            <ul class="divide-y divide-slate-100 text-sm">
                <li v-for="v in lowStock" :key="v.id" class="py-2 flex justify-between">
                    <span>{{ v.name }} <span class="text-slate-400">{{ v.sku }}</span></span>
                    <span :class="v.stock === 0 ? 'text-red-600 font-semibold' : 'text-amber-700'">{{ v.stock }} left</span>
                </li>
            </ul>
        </div>
    </AppLayout>
</template>
