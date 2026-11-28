<script setup>
import SecondaryButton from '@/Components/SecondaryButton.vue';
import { formatCurrency } from '@/utils/format';
import axios from 'axios';
import { computed, onBeforeUnmount, ref, watch } from 'vue';

/*
 * Prix suggéré pour le jeu et le launcher choisis. La suggestion vient du
 * serveur (`seller.games.price-suggestion`) ; le vendeur la prend d'un clic ou
 * garde son prix. La zone annonce son contenu sans voler le focus.
 */
const props = defineProps({
    gameId: {
        type: Number,
        default: null,
    },
    launcher: {
        type: String,
        default: '',
    },
});

const emit = defineEmits(['use']);

const suggestion = ref(null);
const state = ref('idle'); // idle | loading | done | error

let controller = null;

const load = async () => {
    controller?.abort();
    suggestion.value = null;

    if (props.gameId === null || props.launcher === '') {
        state.value = 'idle';

        return;
    }

    controller = new AbortController();
    state.value = 'loading';

    try {
        const { data } = await axios.get(route('seller.games.price-suggestion'), {
            params: { game_id: props.gameId, launcher: props.launcher },
            signal: controller.signal,
        });

        suggestion.value = data.suggestion;
        state.value = 'done';
    } catch (error) {
        if (!axios.isCancel(error)) {
            state.value = 'error';
        }
    }
};

watch(() => [props.gameId, props.launcher], load, { immediate: true });

onBeforeUnmount(() => controller?.abort());

const reason = computed(() => {
    const { source, reference, floored } = suggestion.value ?? {};
    const origin =
        source === 'offer'
            ? "l'offre la moins chère"
            : 'le prix initial du jeu';

    if (floored) {
        return `Prix minimum de ${formatCurrency(0.5)} : ${origin} est à ${formatCurrency(reference)}.`;
    }

    return source === 'offer'
        ? `0,01 € sous l'offre la moins chère (${formatCurrency(reference)}).`
        : `90 % du prix initial du jeu (${formatCurrency(reference)}), faute d'offre.`;
});

const message = computed(() => {
    if (state.value === 'loading') {
        return 'Calcul du prix suggéré…';
    }

    if (state.value === 'error') {
        return 'Le prix suggéré est indisponible pour le moment.';
    }

    if (state.value === 'done' && suggestion.value === null) {
        return 'Pas de prix suggéré : aucune offre ni prix initial pour ce jeu.';
    }

    return '';
});
</script>

<template>
    <div aria-live="polite" aria-atomic="true">
        <div
            v-if="suggestion || message"
            class="flex flex-wrap items-center justify-between gap-3 rounded-md border border-gg-border bg-gg-raised px-4 py-3 text-sm"
        >
            <template v-if="suggestion">
                <p class="min-w-0 break-words text-gg-soft">
                    Prix suggéré
                    <strong class="font-gg-mono text-gg-ink">
                        {{ formatCurrency(suggestion.price) }}
                    </strong>
                    <span class="block">{{ reason }}</span>
                </p>

                <SecondaryButton @click="emit('use', suggestion.price)">
                    Utiliser ce prix
                    <span class="sr-only">
                        de {{ formatCurrency(suggestion.price) }}
                    </span>
                </SecondaryButton>
            </template>

            <p v-else class="text-gg-soft">{{ message }}</p>
        </div>
    </div>
</template>
