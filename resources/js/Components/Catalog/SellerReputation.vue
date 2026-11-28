<script setup>
import { formatRating, formatSales } from '@/utils/format';
import { computed } from 'vue';

const props = defineProps({
    // Note et ventes du vendeur, ou null pour le stock ggdeals.
    reputation: {
        type: Object,
        default: null,
    },
});

const sales = computed(() => formatSales(props.reputation?.sales_count ?? 0));
const rating = computed(() => formatRating(props.reputation?.average));
</script>

<template>
    <span v-if="reputation" data-test="seller-reputation">
        <!-- Le lecteur d'écran lit la note en toutes lettres, pas le glyphe. -->
        <span aria-hidden="true">
            <template v-if="reputation.is_new">
                Nouveau vendeur · {{ sales }}
            </template>
            <template v-else>
                <span class="text-amber-300">★</span> {{ rating }} · {{ sales }}
            </template>
        </span>
        <span class="sr-only">
            <template v-if="reputation.is_new">
                Nouveau vendeur, {{ sales }}
            </template>
            <template v-else>
                Note : {{ rating }} sur 5, {{ sales }}
            </template>
        </span>
    </span>
</template>
