<script setup>
defineProps({ label: String, error: String, hint: String });
</script>
<template>
    <label class="block">
        <span class="block text-sm font-medium text-slate-700 mb-1">{{ label }}</span>
        <slot />
        <span v-if="hint && !error" class="block text-xs text-slate-500 mt-1">{{ hint }}</span>
        <span v-if="error" class="block text-xs text-red-600 mt-1">{{ error }}</span>
    </label>
</template>
