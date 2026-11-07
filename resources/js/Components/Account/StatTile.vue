<script setup>
defineProps({
    label: {
        type: String,
        required: true,
    },
    value: {
        type: String,
        required: true,
    },
    hint: {
        type: String,
        default: null,
    },
});
</script>

<template>
    <div class="min-w-0 rounded-lg border border-gg-border bg-gg-surface p-4">
        <dt class="text-sm text-gg-soft">{{ label }}</dt>
        <dd
            class="mt-1 break-words font-gg-mono text-xl font-medium text-gg-ink"
        >
            {{ value }}
        </dd>
        <dd v-if="hint" class="mt-1 text-xs text-gg-faint">{{ hint }}</dd>
    </div>
</template>
