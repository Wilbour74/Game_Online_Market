<script setup>
defineProps({
    src: {
        type: String,
        default: null,
    },
});
</script>

<template>
    <img
        v-if="src"
        :src="src"
        alt=""
        loading="lazy"
        class="h-10 w-16 shrink-0 rounded object-cover"
    />
    <span v-else class="h-10 w-16 shrink-0 rounded bg-gg-raised" />
</template>
