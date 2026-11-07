<script setup>
import { visitWithFilters } from '@/utils/visit';

const props = defineProps({
    routeName: {
        type: String,
        required: true,
    },
    period: {
        type: [Number, String],
        required: true,
    },
});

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
    </div>
</template>
