<script setup>
// FR-4.1: delivery history for a phone number, pooled across all SocialCart shops.
const props = defineProps({ risk: Object });
const styles = {
    high: ['bg-red-50 border-red-300 text-red-800', '⚠️ High return risk'],
    medium: ['bg-amber-50 border-amber-300 text-amber-800', '⚠️ Some returns'],
    low: ['bg-emerald-50 border-emerald-300 text-emerald-800', '✅ Good delivery record'],
    new: ['bg-slate-50 border-slate-200 text-slate-700', 'New buyer, no delivery history yet'],
};
</script>
<template>
    <div v-if="props.risk && props.risk.phone" :class="['rounded-lg border px-3 py-2 text-sm', (styles[props.risk.level] ?? styles.new)[0]]">
        <div class="font-semibold">{{ (styles[props.risk.level] ?? styles.new)[1] }}</div>
        <div v-if="props.risk.level !== 'new'">
            {{ props.risk.delivered }} delivered, {{ props.risk.returned }} returned across SocialCart
            <span v-if="props.risk.success_rate !== null">({{ props.risk.success_rate }}% success)</span>.
            <span v-if="props.risk.level === 'high'">Call to confirm before sending, or ask for advance payment.</span>
        </div>
        <div v-if="props.risk.shop_orders" class="text-xs opacity-80">{{ props.risk.shop_orders }} order(s) with your shop.</div>
    </div>
</template>
