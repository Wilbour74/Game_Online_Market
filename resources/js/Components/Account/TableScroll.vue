<script setup>
defineProps({
    label: {
        type: String,
        required: true,
    },
    minWidth: {
        type: String,
        default: '40rem',
    },
});
</script>

<template>
    <div
        class="gg-focus relative overflow-x-auto rounded-lg border border-gg-border bg-gg-surface"
        role="region"
        tabindex="0"
        :aria-label="label"
    >
        <table
            class="gg-table w-full text-left text-sm text-gg-ink"
            :style="{ minWidth }"
        >
            <slot />
        </table>
    </div>
</template>
