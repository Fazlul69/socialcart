<script setup>
import { Link, usePage, router } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import { can } from '../lib/http';

defineProps({ title: String });
const page = usePage();
const open = ref(false);
const flash = computed(() => page.props.flash ?? {});
const dismissed = ref(false);
watch(() => page.url, () => { dismissed.value = false; open.value = false; });

const nav = computed(() => [
    { href: '/dashboard', label: 'Dashboard', icon: '🏠', show: true },
    { href: '/orders', label: 'Orders', icon: '📦', show: can(page, 'orders.view') },
    { href: '/orders/create', label: 'New order', icon: '➕', show: can(page, 'orders.create') },
    { href: '/products', label: 'Products', icon: '👕', show: can(page, 'products.view') },
    { href: '/settings/couriers', label: 'Couriers', icon: '🚚', show: can(page, 'settings.manage') },
    { href: '/settings/staff', label: 'Staff', icon: '👥', show: can(page, 'settings.manage') },
    { href: '/settings/shop', label: 'Shop settings', icon: '⚙️', show: can(page, 'settings.manage') },
].filter((i) => i.show));

const active = (href) => page.url === href || (href !== '/dashboard' && page.url.startsWith(href + '?')) || (href === '/orders' && /^\/orders\/\d+/.test(page.url));
</script>

<template>
    <div class="min-h-screen md:flex">
        <aside :class="['fixed inset-y-0 left-0 z-30 w-60 bg-white border-r border-slate-200 transform transition md:static md:translate-x-0', open ? 'translate-x-0' : '-translate-x-full']">
            <div class="px-5 py-4 border-b border-slate-100">
                <div class="text-lg font-bold text-teal-700">SocialCart</div>
                <div class="text-sm text-slate-500 truncate">{{ page.props.tenant?.name }}</div>
            </div>
            <nav class="p-3 space-y-1">
                <Link v-for="item in nav" :key="item.href" :href="item.href"
                      :class="['flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium', active(item.href) ? 'bg-teal-50 text-teal-800' : 'text-slate-700 hover:bg-slate-50']">
                    <span>{{ item.icon }}</span>{{ item.label }}
                </Link>
            </nav>
            <div class="absolute bottom-0 inset-x-0 p-4 border-t border-slate-100 text-sm">
                <div class="font-medium">{{ page.props.auth?.user.name }}</div>
                <div class="text-slate-500 text-xs">{{ page.props.auth?.user.role_label }} · {{ page.props.tenant?.plan }}</div>
                <button class="mt-2 text-teal-700 hover:underline" @click="router.post('/logout')">Sign out</button>
            </div>
        </aside>
        <div v-if="open" class="fixed inset-0 z-20 bg-black/30 md:hidden" @click="open = false" />

        <div class="flex-1 min-w-0">
            <header class="sticky top-0 z-10 bg-white/90 backdrop-blur border-b border-slate-200 px-4 py-3 flex items-center gap-3">
                <button class="md:hidden text-2xl leading-none" @click="open = true" aria-label="Menu">☰</button>
                <h1 class="text-lg font-semibold truncate">{{ title }}</h1>
                <div class="ml-auto flex gap-2"><slot name="actions" /></div>
            </header>
            <main class="p-4 md:p-6 max-w-6xl">
                <div v-if="!dismissed && (flash.success || flash.error)"
                     :class="['mb-4 rounded-lg px-4 py-3 text-sm flex gap-3', flash.error ? 'bg-red-50 text-red-800 border border-red-200' : 'bg-emerald-50 text-emerald-800 border border-emerald-200']">
                    <span class="flex-1">{{ flash.error || flash.success }}</span>
                    <button @click="dismissed = true">✕</button>
                </div>
                <slot />
            </main>
        </div>
    </div>
</template>
