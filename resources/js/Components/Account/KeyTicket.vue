<script setup>
defineProps({
    label: {
        type: String,
        required: true,
    },
    code: {
        type: String,
        required: true,
    },
    caption: {
        type: String,
        required: true,
    },
    // Couleur du fond derrière le ticket, reprise par les deux encoches.
    notchClass: {
        type: String,
        default: 'bg-gg-bg',
    },
});
</script>

<template>
    <div
        aria-hidden="true"
        class="relative flex overflow-hidden rounded-xl bg-gg-surface text-gg-ink"
    >
        <div
            class="flex w-16 shrink-0 items-center justify-center bg-gg-raised font-gg-display text-xl font-bold text-gg-lime"
        >
            gg
        </div>

        <span
            class="absolute -top-2.5 left-[3.25rem] h-5 w-5 rounded-full"
            :class="notchClass"
        />
        <span
            class="absolute -bottom-2.5 left-[3.25rem] h-5 w-5 rounded-full"
            :class="notchClass"
        />

        <div
            class="min-w-0 flex-1 border-l-2 border-dashed border-gg-field px-5 py-4"
        >
            <p class="text-xs text-gg-faint">{{ label }}</p>
            <p class="mt-1 truncate font-gg-mono text-base tracking-wider">
                {{ code }}
            </p>
            <p class="mt-1 text-xs text-gg-soft">{{ caption }}</p>
        </div>
    </div>
</template>
