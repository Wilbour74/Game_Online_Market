<script setup>
const model = defineModel({
    type: String,
    default: '',
});

defineProps({
    options: {
        type: Array,
        required: true,
    },
});
</script>

<template>
    <select
        v-model="model"
        class="min-h-11 rounded-md border-gg-field bg-gg-raised text-gg-ink focus:border-gg-lime focus:ring-gg-lime"
    >
        <option
            v-for="option in options"
            :key="option.value"
            :value="option.value"
        >
            {{ option.label }}
        </option>
    </select>
</template>
