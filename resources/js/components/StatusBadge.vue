<script setup>
const props = defineProps({ status: String });
const colors = {
    new: 'bg-sky-100 text-sky-800', confirmed: 'bg-indigo-100 text-indigo-800', packed: 'bg-violet-100 text-violet-800',
    dispatched: 'bg-amber-100 text-amber-800', delivered: 'bg-emerald-100 text-emerald-800', hold: 'bg-orange-100 text-orange-800',
    cancelled: 'bg-slate-200 text-slate-700', returned: 'bg-red-100 text-red-800',
};
</script>
<template>
    <span :class="['inline-block rounded-full px-2 py-0.5 text-xs font-semibold capitalize', colors[props.status] ?? 'bg-slate-100']">{{ props.status }}</span>
</template>
