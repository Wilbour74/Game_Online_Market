<script setup>
import { formatCurrency } from '@/utils/format';
import { computed } from 'vue';

// Sous-total, économie, frais de service puis total : les mêmes lignes dans le
// panier et sur la page de confirmation, et le total est celui que Stripe encaisse.
const props = defineProps({
    subtotal: {
        type: Number,
        required: true,
    },
    savings: {
        type: Number,
        default: 0,
    },
    serviceFee: {
        type: Number,
        default: 0,
    },
    total: {
        type: Number,
        required: true,
    },
    subtotalLabel: {
        type: String,
        default: 'Sous-total',
    },
    large: {
        type: Boolean,
        default: false,
    },
});

const showFee = computed(() => props.serviceFee > 0);
</script>

<template>
    <dl class="space-y-2 text-sm" data-test="order-totals">
        <div class="flex items-center justify-between gap-4">
            <dt class="text-slate-300">{{ subtotalLabel }}</dt>
            <dd class="font-gg-mono text-slate-100">{{ formatCurrency(subtotal) }}</dd>
        </div>
        <div v-if="savings > 0" class="flex items-center justify-between gap-4">
            <dt class="text-slate-300">Économie sur le prix officiel</dt>
            <dd class="font-gg-mono font-semibold text-orange-300">
                <span class="sr-only">Moins </span><span aria-hidden="true">−</span>{{ formatCurrency(savings) }}
            </dd>
        </div>
        <div v-if="showFee" class="flex items-center justify-between gap-4">
            <dt class="text-slate-300">Frais de service</dt>
            <dd class="font-gg-mono text-slate-100">{{ formatCurrency(serviceFee) }}</dd>
        </div>
        <div class="flex items-center justify-between gap-4 border-t border-white/10 pt-3">
            <dt class="font-semibold text-white" :class="large ? 'text-base' : ''">Total à payer</dt>
            <dd class="font-gg-mono font-bold text-lime-400" :class="large ? 'text-xl' : 'text-lg'">
                {{ formatCurrency(total) }}
            </dd>
        </div>
    </dl>
</template>
