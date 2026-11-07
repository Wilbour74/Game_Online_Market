<script setup>
defineProps({
    title: {
        type: String,
        required: true,
    },
    description: {
        type: String,
        default: null,
    },
});
</script>

<template>
    <div
        class="rounded-lg border border-dashed border-gg-border px-6 py-10 text-center"
    >
        <p class="font-gg-display text-lg font-semibold text-gg-ink">
            {{ title }}
        </p>
        <p v-if="description" class="mx-auto mt-2 max-w-md text-sm text-gg-soft">
            {{ description }}
        </p>
        <div v-if="$slots.default" class="mt-4">
            <slot />
        </div>
    </div>
</template>
