<script setup>
defineProps({
    promotion: {
        type: Number,
        default: null,
    },
});
</script>

<template>
    <span v-if="promotion" class="font-gg-mono text-gg-promo">
        -{{ promotion }} %
    </span>
    <span v-else class="font-gg-mono text-gg-faint">
        <span aria-hidden="true">—</span>
        <span class="sr-only">Aucune</span>
    </span>
</template>
