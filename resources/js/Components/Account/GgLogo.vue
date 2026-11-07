<script setup>
defineProps({
    // Sur un fond citron, le carré passe en sombre.
    onLime: {
        type: Boolean,
        default: false,
    },
});
</script>

<template>
    <span class="flex items-center gap-2">
        <span
            aria-hidden="true"
            class="flex h-8 w-8 items-center justify-center rounded-md font-gg-display text-sm font-bold"
            :class="onLime ? 'bg-gg-bg text-gg-lime' : 'bg-gg-lime text-gg-bg'"
        >
            gg
        </span>
        <span
            class="font-gg-display text-lg font-bold"
            :class="onLime ? 'text-gg-bg' : 'text-gg-ink'"
        >
            ggdeals
        </span>
    </span>
</template>
