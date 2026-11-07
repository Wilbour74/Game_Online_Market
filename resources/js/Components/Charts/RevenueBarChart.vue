<script setup>
import {
    formatCompactCurrency,
    formatCurrency,
    formatLongDay,
    formatShortDay,
} from '@/utils/format';
import { computed } from 'vue';
import { Bar } from 'vue-chartjs';
import { colors, motion, pointerEvents, tooltipStyle } from './theme';

const props = defineProps({
    // [{ date: 'YYYY-MM-DD', revenue }]
    series: {
        type: Array,
        required: true,
    },
    label: {
        type: String,
        required: true,
    },
});

const total = computed(() =>
    props.series.reduce((sum, point) => sum + Number(point.revenue), 0),
);

const best = computed(() =>
    props.series.reduce(
        (top, point) =>
            !top || Number(point.revenue) > Number(top.revenue) ? point : top,
        null,
    ),
);

const ariaLabel = computed(() => {
    const summary = `${props.label}, en barres par jour. Total ${formatCurrency(total.value)}.`;

    return best.value
        ? `${summary} Meilleur jour : ${formatLongDay(best.value.date)}, ${formatCurrency(best.value.revenue)}.`
        : summary;
});

const data = computed(() => ({
    labels: props.series.map((point) => point.date),
    datasets: [
        {
            data: props.series.map((point) => Number(point.revenue)),
            backgroundColor: colors.lime,
            hoverBackgroundColor: colors.ink,
            borderRadius: 4,
            barPercentage: 0.7,
            categoryPercentage: 1,
            maxBarThickness: 24,
        },
    ],
}));

const options = {
    responsive: true,
    events: pointerEvents,
    maintainAspectRatio: false,
    animation: motion(),
    interaction: { mode: 'index', intersect: false },
    plugins: {
        tooltip: {
            ...tooltipStyle,
            callbacks: {
                title: ([item]) => formatLongDay(item.label),
                label: (item) => formatCurrency(item.parsed.y),
            },
        },
    },
    scales: {
        x: {
            grid: { display: false },
            border: { color: colors.border },
            ticks: {
                color: colors.faint,
                autoSkip: true,
                maxTicksLimit: 6,
                maxRotation: 0,
                callback(value) {
                    return formatShortDay(this.getLabelForValue(value));
                },
            },
        },
        y: {
            beginAtZero: true,
            grid: { color: colors.border },
            border: { display: false },
            ticks: {
                color: colors.faint,
                maxTicksLimit: 5,
                callback: (value) => formatCompactCurrency(value),
            },
        },
    },
};
</script>

<template>
    <div>
        <div class="relative h-64 min-w-0">
            <Bar :data="data" :options="options" :aria-label="ariaLabel" />
        </div>

        <details class="mt-3">
            <summary
                class="gg-focus flex min-h-11 cursor-pointer items-center rounded-md text-sm text-gg-soft hover:text-gg-ink"
            >
                Voir les données en tableau
            </summary>

            <div
                class="gg-focus mt-2 max-h-64 overflow-y-auto"
                role="region"
                tabindex="0"
                :aria-label="`${label}, données par jour`"
            >
                <table class="gg-table w-full text-left text-sm">
                    <thead>
                        <tr>
                            <th scope="col">Date</th>
                            <th scope="col" class="text-right">Montant</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="point in series" :key="point.date">
                            <td>{{ formatLongDay(point.date) }}</td>
                            <td class="text-right font-gg-mono">
                                {{ formatCurrency(point.revenue) }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </details>
    </div>
</template>
