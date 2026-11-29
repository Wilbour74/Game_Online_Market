<script setup>
import SecondaryButton from '@/Components/SecondaryButton.vue';
import { onBeforeUnmount, ref } from 'vue';

const props = defineProps({
    value: {
        type: String,
        required: true,
    },
    label: {
        type: String,
        required: true,
    },
});

const message = ref('');
let timer = null;

// navigator.clipboard n'existe qu'en contexte securise (HTTPS ou localhost).
const legacyCopy = () => {
    const field = document.createElement('textarea');

    field.value = props.value;
    field.setAttribute('readonly', '');
    field.style.position = 'fixed';
    field.style.opacity = '0';
    document.body.appendChild(field);
    field.select();

    const copied = document.execCommand('copy');

    field.remove();

    return copied;
};

const copy = async () => {
    let copied = false;

    try {
        await navigator.clipboard.writeText(props.value);
        copied = true;
    } catch {
        copied = legacyCopy();
    }

    message.value = copied ? 'Clé copiée' : 'Copie impossible';

    clearTimeout(timer);
    timer = setTimeout(() => (message.value = ''), 2500);
};

onBeforeUnmount(() => clearTimeout(timer));
</script>

<template>
    <div class="flex items-center gap-3">
        <SecondaryButton :aria-label="label" @click="copy">
            Copier
        </SecondaryButton>
        <span role="status" class="text-sm text-gg-soft">{{ message }}</span>
    </div>
</template>
