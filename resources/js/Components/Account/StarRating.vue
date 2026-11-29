<script setup>
import { formatRating } from '@/utils/format';
import { computed } from 'vue';

const props = defineProps({
    // Note de 1 à 5, éventuellement décimale (moyenne).
    value: {
        type: Number,
        required: true,
    },
});

// Une étoile pleine par point entier, arrondi au plus proche.
const filled = computed(() => Math.round(props.value));
</script>

<template>
    <!-- Les glyphes sont décoratifs : le lecteur d'écran lit la note en toutes lettres. -->
    <span
        role="img"
        :aria-label="`Note : ${formatRating(value)} sur 5`"
        class="inline-flex text-base leading-none"
    >
        <span
            v-for="n in 5"
            :key="n"
            aria-hidden="true"
            :class="n <= filled ? 'text-gg-wait' : 'text-gg-field'"
        >
            ★
        </span>
    </span>
</template>
