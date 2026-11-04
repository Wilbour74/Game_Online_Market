<script setup>
defineProps({
    title: {
        type: String,
        default: null,
    },
    description: {
        type: String,
        default: null,
    },
});
</script>

<template>
    <section
        class="min-w-0 rounded-lg border border-gg-border bg-gg-surface p-4 sm:p-6"
    >
        <header v-if="title" class="mb-4">
            <h2 class="font-gg-display text-lg font-semibold text-gg-ink">
                {{ title }}
            </h2>
            <p v-if="description" class="mt-1 text-sm text-gg-faint">
                {{ description }}
            </p>
        </header>

        <slot />
    </section>
</template>
