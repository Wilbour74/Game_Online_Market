<script setup>
import DangerButton from '@/Components/DangerButton.vue';
import Modal from '@/Components/Modal.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import { useId } from 'vue';

const props = defineProps({
    show: {
        type: Boolean,
        default: false,
    },
    title: {
        type: String,
        required: true,
    },
    confirmLabel: {
        type: String,
        required: true,
    },
    danger: {
        type: Boolean,
        default: true,
    },
    disabled: {
        type: Boolean,
        default: false,
    },
});

const emit = defineEmits(['close', 'confirm']);

const titleId = useId();

// Entrée dans un champ passe ici aussi : le bouton désactivé ne suffit pas.
const submit = () => {
    if (!props.disabled) {
        emit('confirm');
    }
};
</script>

<template>
    <Modal
        :show="show"
        max-width="md"
        :labelledby="titleId"
        @close="emit('close')"
    >
        <form class="p-6" novalidate @submit.prevent="submit">
            <h2
                :id="titleId"
                class="font-gg-display text-lg font-semibold text-gg-ink"
            >
                {{ title }}
            </h2>

            <div class="mt-2 space-y-4 text-sm text-gg-soft">
                <slot />
            </div>

            <div
                class="mt-6 flex flex-col-reverse gap-3 sm:flex-row sm:justify-end"
            >
                <SecondaryButton @click="emit('close')">Annuler</SecondaryButton>

                <component
                    :is="danger ? DangerButton : PrimaryButton"
                    type="submit"
                    :disabled="disabled"
                >
                    {{ confirmLabel }}
                </component>
            </div>
        </form>
    </Modal>
</template>
