<script setup>
import { formatNumber, formatPercent } from '@/utils/format';
import { computed } from 'vue';
import { Pie } from 'vue-chartjs';
import {
    capSlices,
    colors,
    motion,
    pointerEvents,
    tooltipStyle,
} from './theme';

const props = defineProps({
    // [{ label, value, color }]
    slices: {
        type: Array,
        required: true,
    },
    label: {
        type: String,
        required: true,
    },
    format: {
        type: Function,
        default: formatNumber,
    },
    emptyText: {
        type: String,
        default: 'Aucune donnée sur cette période.',
    },
});

const parts = computed(() => capSlices(props.slices));

const total = computed(() =>
    parts.value.reduce((sum, slice) => sum + slice.value, 0),
);

const share = (value) => formatPercent(total.value ? value / total.value : 0);

const ariaLabel = computed(() => {
    const details = parts.value
        .map(
            (slice) =>
                `${slice.label} : ${props.format(slice.value)} (${share(slice.value)})`,
        )
        .join(', ');

    return `${props.label}, en camembert. ${details}.`;
});

const data = computed(() => ({
    labels: parts.value.map((slice) => slice.label),
    datasets: [
        {
            data: parts.value.map((slice) => slice.value),
            backgroundColor: parts.value.map((slice) => slice.color),
            borderColor: colors.surface,
            borderWidth: 2,
            hoverOffset: 4,
        },
    ],
}));

const options = {
    responsive: true,
    events: pointerEvents,
    maintainAspectRatio: false,
    animation: motion(),
    layout: { padding: 4 },
    plugins: {
        tooltip: {
            ...tooltipStyle,
            callbacks: {
                title: ([item]) => item.label,
                label: (item) =>
                    `${props.format(item.parsed)} (${share(item.parsed)})`,
            },
        },
    },
};
</script>

<template>
    <p v-if="total === 0" class="text-sm text-gg-soft">
        {{ emptyText }}
    </p>

    <div v-else class="flex flex-col items-center gap-4 sm:flex-row">
        <div class="relative h-44 w-44 shrink-0 sm:h-36 sm:w-36">
            <Pie :data="data" :options="options" :aria-label="ariaLabel" />
        </div>

        <ul :aria-label="label" class="w-full min-w-0 flex-1 space-y-2 text-sm">
            <li
                v-for="slice in parts"
                :key="slice.label"
                class="flex items-baseline gap-2"
            >
                <span
                    aria-hidden="true"
                    class="h-3 w-3 shrink-0 self-center rounded-sm"
                    :style="{ backgroundColor: slice.color }"
                />
                <!-- Une phrase pour les lecteurs d'écran : les trois colonnes
                     seraient lues collées (NVDA : « Disponible1221 % »). -->
                <span class="sr-only">
                    {{ `${slice.label} : ${format(slice.value)} (${share(slice.value)})` }}
                </span>
                <span
                    aria-hidden="true"
                    class="min-w-0 flex-1 break-words text-gg-soft"
                >
                    {{ slice.label }}
                </span>
                <span
                    aria-hidden="true"
                    class="whitespace-nowrap font-gg-mono text-gg-ink"
                >
                    {{ format(slice.value) }}
                </span>
                <span
                    aria-hidden="true"
                    class="w-10 shrink-0 text-right font-gg-mono text-gg-faint"
                >
                    {{ share(slice.value) }}
                </span>
            </li>
        </ul>
    </div>
</template>
