<script setup>
import ConfirmModal from '@/Components/Account/ConfirmModal.vue';
import { useForm } from '@inertiajs/vue3';

const props = defineProps({
    show: {
        type: Boolean,
        default: false,
    },
    gameKey: {
        type: Object,
        default: null,
    },
    routeName: {
        type: String,
        required: true,
    },
    title: {
        type: String,
        required: true,
    },
    confirmLabel: {
        type: String,
        required: true,
    },
});

const emit = defineEmits(['close']);

const form = useForm({});

const remove = () => {
    form.delete(route(props.routeName, props.gameKey.id), {
        preserveScroll: true,
        onFinish: () => emit('close'),
    });
};
</script>

<template>
    <ConfirmModal
        :show="show"
        :title="title"
        :confirm-label="confirmLabel"
        :disabled="form.processing"
        @close="emit('close')"
        @confirm="remove"
    >
        <p class="break-words"><slot /></p>
    </ConfirmModal>
</template>
