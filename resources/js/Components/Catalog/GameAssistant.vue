<script setup>
import axios from 'axios';
import { nextTick, ref, watch } from 'vue';

// Noms des jeux du catalogue recommandés par la dernière réponse : la page les affiche.
const emit = defineEmits(['recommend']);

const isOpen = ref(false);
const isLoading = ref(false);
const input = ref('');
const inputElement = ref(null);
const toggleButton = ref(null);
const messagesElement = ref(null);
const messages = ref([
    {
        role: 'assistant',
        content: 'Bonjour ! Décris les jeux que tu aimes ou ce que tu recherches, et je te proposerai un jeu du catalogue.',
    },
]);

watch(messages, async () => {
    await nextTick();
    if (messagesElement.value) {
        messagesElement.value.scrollTop = messagesElement.value.scrollHeight;
    }
}, { deep: true });

const toggle = async () => {
    isOpen.value = !isOpen.value;
    await nextTick();

    if (isOpen.value) {
        inputElement.value?.focus();
    } else {
        toggleButton.value?.focus();
    }
};

const send = async () => {
    const content = input.value.trim();

    if (!content || isLoading.value) {
        return;
    }

    messages.value.push({ role: 'user', content });
    input.value = '';
    isLoading.value = true;

    try {
        const response = await axios.post(route('games.chat'), {
            // Seuls le rôle et le texte partent, coupé à la limite du serveur :
            // une longue réponse refuserait sinon toutes les questions suivantes.
            messages: messages.value.slice(-12).map(({ role, content }) => ({
                role,
                content: content.slice(0, 1000),
            })),
        });
        const recommendations = response.data.recommendations ?? [];

        messages.value.push({ role: 'assistant', content: response.data.answer, recommendations });

        if (recommendations.length > 0) {
            emit('recommend', recommendations);
        }
    } catch (error) {
        messages.value.push({
            role: 'assistant',
            content: error.response?.data?.message
                ?? 'Impossible de joindre le conseiller jeux. Réessaie dans un instant.',
        });
    } finally {
        isLoading.value = false;
        await nextTick();
        inputElement.value?.focus();
    }
};
</script>

<template>
    <div class="fixed bottom-4 right-4 z-40">
        <section
            v-if="isOpen"
            id="game-assistant-panel"
            class="mb-3 flex max-h-[min(70vh,38rem)] w-[calc(100vw-2rem)] flex-col overflow-hidden rounded-xl border border-gg-border bg-gg-surface text-gg-ink shadow-2xl sm:w-96"
            role="dialog"
            aria-modal="false"
            aria-label="Conseiller jeux"
        >
            <header class="flex items-center justify-between border-b border-gg-border px-4 py-3">
                <div>
                    <h2 class="font-semibold">Conseiller jeux</h2>
                    <p class="text-xs text-gg-soft">Propulsé par Ollama</p>
                </div>
                <button
                    type="button"
                    class="gg-focus inline-flex min-h-11 min-w-11 items-center justify-center rounded-md text-xl text-gg-soft hover:bg-gg-raised hover:text-gg-ink"
                    aria-label="Fermer le conseiller jeux"
                    @click="toggle"
                >
                    ×
                </button>
            </header>

            <div
                ref="messagesElement"
                class="min-h-40 flex-1 space-y-3 overflow-y-auto p-4"
                aria-live="polite"
                aria-label="Conversation avec le conseiller jeux"
            >
                <div
                    v-for="(message, index) in messages"
                    :key="index"
                    class="max-w-[90%] whitespace-pre-wrap rounded-lg px-3 py-2 text-sm"
                    :class="message.role === 'user'
                        ? 'ml-auto bg-gg-lime text-gg-bg'
                        : 'bg-gg-raised text-gg-ink'"
                >
                    {{ message.content }}
                    <template v-if="message.recommendations?.length">
                        <ul class="mt-2 list-disc space-y-0.5 pl-5 font-medium">
                            <li v-for="name in message.recommendations" :key="name">{{ name }}</li>
                        </ul>
                        <button
                            type="button"
                            class="gg-link mt-2 block text-left text-xs"
                            @click="emit('recommend', message.recommendations)"
                        >
                            Afficher {{ message.recommendations.length === 1 ? 'ce jeu' : `ces ${message.recommendations.length} jeux` }} dans le catalogue
                        </button>
                    </template>
                </div>
                <p v-if="isLoading" class="text-sm text-gg-soft" role="status">
                    Le conseiller réfléchit…
                </p>
            </div>

            <form class="flex gap-2 border-t border-gg-border p-3" @submit.prevent="send">
                <label class="sr-only" for="game-assistant-input">Votre question sur les jeux</label>
                <input
                    id="game-assistant-input"
                    ref="inputElement"
                    v-model="input"
                    type="text"
                    maxlength="1000"
                    autocomplete="off"
                    placeholder="Parle-moi d’un jeu…"
                    class="gg-focus min-h-11 min-w-0 flex-1 rounded-md border-gg-border bg-gg-bg text-sm text-gg-ink placeholder:text-gg-faint"
                    :disabled="isLoading"
                >
                <button
                    type="submit"
                    class="gg-btn-primary"
                    :disabled="isLoading || !input.trim()"
                >
                    Envoyer
                </button>
            </form>
        </section>

        <button
            ref="toggleButton"
            type="button"
            class="gg-btn-primary ml-auto flex min-h-12 rounded-full px-5 shadow-lg"
            :aria-expanded="isOpen ? 'true' : 'false'"
            :aria-controls="isOpen ? 'game-assistant-panel' : undefined"
            @click="toggle"
        >
            {{ isOpen ? 'Fermer' : 'Conseiller jeux' }}
        </button>
    </div>
</template>
