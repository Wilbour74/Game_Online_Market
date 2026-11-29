<script setup>
import { computed } from 'vue';

const props = defineProps({
    tone: {
        type: String,
        default: 'success',
    },
    dismissible: {
        type: Boolean,
        default: false,
    },
});

const emit = defineEmits(['dismiss']);

const accent = computed(
    () =>
        ({
            success: 'border-l-gg-lime',
            error: 'border-l-gg-danger',
            wait: 'border-l-gg-wait',
        })[props.tone],
);
</script>

<template>
    <div
        :role="tone === 'error' ? 'alert' : 'status'"
        class="flex items-center justify-between gap-3 rounded-md border border-l-4 border-gg-border bg-gg-raised px-4 py-1 text-sm text-gg-ink"
        :class="accent"
    >
        <p class="min-w-0 break-words py-2"><slot /></p>

        <button
            v-if="dismissible"
            type="button"
            class="gg-focus -me-2 inline-flex min-h-11 shrink-0 items-center rounded-md px-2 text-xs text-gg-soft underline underline-offset-2 hover:text-gg-ink"
            @click="emit('dismiss')"
        >
            Fermer
        </button>
    </div>
</template>
