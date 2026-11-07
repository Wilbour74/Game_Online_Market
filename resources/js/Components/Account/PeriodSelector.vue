<script setup>
import { visitWithFilters } from '@/utils/visit';
import { ref, watch } from 'vue';

const props = defineProps({
    routeName: {
        type: String,
        required: true,
    },
    period: {
        type: [Number, String],
        required: true,
    },
    // Phrase lue par les lecteurs d'écran après un changement de période.
    summary: {
        type: String,
        default: '',
    },
});

// Vide au chargement : une zone live n'annonce que ce qui change ensuite.
const announced = ref('');

watch(
    () => props.period,
    () => {
        announced.value = props.summary;
    },
);

const emit = defineEmits(['loading']);

const periods = [7, 30, 90];

const select = (period) => {
    if (period === Number(props.period)) {
        return;
    }

    visitWithFilters(
        props.routeName,
        { period },
        {
            onStart: () => emit('loading', true),
            onFinish: () => emit('loading', false),
        },
    );
};
</script>

<template>
    <div role="group" aria-label="Période" class="flex gap-2">
        <button
            v-for="value in periods"
            :key="value"
            type="button"
            class="gg-focus inline-flex min-h-11 min-w-11 items-center justify-center rounded-md border px-3 text-sm"
            :class="
                value === Number(period)
                    ? 'border-gg-lime bg-gg-lime font-medium text-gg-bg'
                    : 'border-gg-border text-gg-ink hover:bg-gg-raised'
            "
            :aria-pressed="value === Number(period)"
            @click="select(value)"
        >
            {{ value }} jours
        </button>
        <p class="sr-only" aria-live="polite">{{ announced }}</p>
    </div>
</template>
