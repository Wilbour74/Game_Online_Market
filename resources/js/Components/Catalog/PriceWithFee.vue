<script setup>
import { formatCurrency } from '@/utils/format';
import { computed } from 'vue';

// « 24,99 € + 0,75 € de frais = 25,74 € » : le prix final, frais de service
// compris, visible sans clic. Sans frais (réglage à 0), seul le prix s'affiche.
const props = defineProps({
    price: {
        type: Number,
        required: true,
    },
    fee: {
        type: Number,
        default: 0,
    },
    finalPrice: {
        type: Number,
        required: true,
    },
});

const hasFee = computed(() => props.fee > 0);
</script>

<template>
    <span v-if="hasFee" class="inline-block" data-test="price-with-fee">
        <span class="font-gg-mono font-bold text-lime-400">{{ formatCurrency(price) }}</span>
        <span class="text-slate-300">
            <span aria-hidden="true"> + </span>
            <span class="sr-only">, plus </span>{{ formatCurrency(fee) }} de frais
            <span aria-hidden="true">= </span>
            <span class="sr-only">, soit </span>
        </span>
        <strong class="font-gg-mono text-white">{{ formatCurrency(finalPrice) }}</strong>
    </span>
    <span v-else class="font-gg-mono font-bold text-lime-400">{{ formatCurrency(price) }}</span>
</template>
