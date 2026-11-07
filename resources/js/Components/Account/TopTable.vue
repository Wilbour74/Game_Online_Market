<script setup>
import { formatCurrency, formatNumber } from '@/utils/format';

defineProps({
    label: {
        type: String,
        required: true,
    },
    nameHeading: {
        type: String,
        required: true,
    },
    rows: {
        type: Array,
        required: true,
    },
});
</script>

<template>
    <p v-if="rows.length === 0" class="text-sm text-gg-soft">
        Aucune vente sur cette période.
    </p>

    <div
        v-else
        class="gg-focus -mx-4 overflow-x-auto sm:-mx-6"
        role="region"
        tabindex="0"
        :aria-label="label"
    >
        <table class="gg-table w-full min-w-[20rem] text-left text-sm">
            <thead>
                <tr>
                    <th scope="col">{{ nameHeading }}</th>
                    <th scope="col" class="text-right">Ventes</th>
                    <th scope="col" class="text-right">Revenus</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="(row, index) in rows" :key="index">
                    <td class="break-words">
                        <span class="text-gg-faint">{{ index + 1 }}.</span>
                        {{ row.name }}
                    </td>
                    <td class="text-right font-gg-mono">
                        {{ formatNumber(row.units_sold) }}
                    </td>
                    <td class="whitespace-nowrap text-right font-gg-mono">
                        {{ formatCurrency(row.revenue) }}
                    </td>
                </tr>
            </tbody>
        </table>
    </div>
</template>
