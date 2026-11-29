<script setup>
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import TextInput from '@/Components/TextInput.vue';
import { ref } from 'vue';

// Les attributs (type, autocomplete, required...) vont directement au champ.
defineOptions({ inheritAttrs: false });

const model = defineModel({
    type: [String, Number],
    required: true,
});

defineProps({
    id: {
        type: String,
        required: true,
    },
    label: {
        type: String,
        required: true,
    },
    error: {
        type: String,
        default: null,
    },
    labelHidden: {
        type: Boolean,
        default: false,
    },
});

const input = ref(null);

defineExpose({
    focus: () => input.value.focus(),
    validity: () => input.value?.validity() ?? null,
});
</script>

<template>
    <div>
        <InputLabel
            :for="id"
            :value="label"
            :class="{ 'sr-only': labelHidden }"
        />

        <TextInput
            :id="id"
            ref="input"
            v-model="model"
            v-bind="$attrs"
            class="mt-1 block w-full"
            :error="error"
        />

        <InputError class="mt-2" :field-id="id" :message="error" />

        <slot name="after" />
    </div>
</template>
