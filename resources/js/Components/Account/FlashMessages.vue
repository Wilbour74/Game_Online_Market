<script setup>
import Notice from '@/Components/Account/Notice.vue';
import { usePage } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';

const page = usePage();
const flash = computed(() => page.props.flash ?? {});

// Chaque visite renvoie un nouvel objet : un message refermé ne le reste que
// jusqu'à la réponse suivante.
const dismissed = ref([]);

watch(flash, () => {
    dismissed.value = [];
});

const messages = computed(() =>
    [
        { tone: 'success', text: flash.value.success },
        { tone: 'error', text: flash.value.error },
    ].filter(({ tone, text }) => text && !dismissed.value.includes(tone)),
);
</script>

<template>
    <div v-if="messages.length > 0" class="space-y-2">
        <Notice
            v-for="message in messages"
            :key="message.tone"
            :tone="message.tone"
            dismissible
            @dismiss="dismissed.push(message.tone)"
        >
            {{ message.text }}
        </Notice>
    </div>
</template>
