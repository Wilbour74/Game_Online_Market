<script setup>
import { errorId } from '@/utils/forms';
import { onMounted, ref, useAttrs } from 'vue';

const model = defineModel({
    type: [String, Number],
    required: true,
});

defineProps({
    error: {
        type: String,
        default: null,
    },
});

const attrs = useAttrs();
const input = ref(null);

onMounted(() => {
    if (input.value.hasAttribute('autofocus')) {
        input.value.focus();
    }
});

defineExpose({
    focus: () => input.value.focus(),
    // État de validité du navigateur, par exemple `badInput` d'un champ numérique.
    validity: () => input.value?.validity ?? null,
});
</script>

<template>
    <input
        class="min-h-11 rounded-md bg-gg-raised text-gg-ink placeholder-gg-faint"
        :class="
            error
                ? 'border-gg-danger focus:border-gg-danger focus:ring-gg-danger'
                : 'border-gg-field focus:border-gg-lime focus:ring-gg-lime'
        "
        :aria-invalid="error ? 'true' : undefined"
        :aria-describedby="error && attrs.id ? errorId(attrs.id) : undefined"
        v-model="model"
        ref="input"
    />
</template>
