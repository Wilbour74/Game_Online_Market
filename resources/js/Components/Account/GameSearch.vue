<script setup>
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import axios from 'axios';
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue';

const game = defineModel({
    type: Object,
    default: null,
});

const props = defineProps({
    id: {
        type: String,
        required: true,
    },
    error: {
        type: String,
        default: null,
    },
});

const DEBOUNCE_MS = 300;
const MIN_LENGTH = 2;

const input = ref(null);
const changeButton = ref(null);
const query = ref('');
const results = ref([]);
const activeIndex = ref(-1);
const expanded = ref(false);
const state = ref('idle'); // idle | loading | done | error

const listboxId = computed(() => `${props.id}-resultats`);
const optionId = (index) => `${props.id}-option-${index}`;
const activeId = computed(() =>
    expanded.value && activeIndex.value >= 0
        ? optionId(activeIndex.value)
        : undefined,
);

const statusMessage = computed(() => {
    if (state.value === 'loading') {
        return 'Recherche en cours…';
    }

    if (state.value === 'error') {
        return 'La recherche a échoué. Réessayez.';
    }

    if (state.value === 'done') {
        return results.value.length === 0
            ? 'Aucun jeu trouvé.'
            : `${results.value.length} résultat(s).`;
    }

    return '';
});

let timer = null;
let controller = null;

const cancelSearch = () => {
    clearTimeout(timer);
    controller?.abort();
};

const search = async (term) => {
    controller = new AbortController();
    const { signal } = controller;

    try {
        const { data } = await axios.get(route('seller.games.search'), {
            params: { q: term },
            signal,
        });

        results.value = data;
        activeIndex.value = data.length > 0 ? 0 : -1;
        expanded.value = data.length > 0;
        state.value = 'done';
    } catch {
        if (!signal.aborted) {
            results.value = [];
            expanded.value = false;
            state.value = 'error';
        }
    }
};

watch(query, (value) => {
    const term = value.trim();

    cancelSearch();

    if (term.length < MIN_LENGTH) {
        results.value = [];
        expanded.value = false;
        activeIndex.value = -1;
        state.value = 'idle';

        return;
    }

    state.value = 'loading';
    timer = setTimeout(() => search(term), DEBOUNCE_MS);
});

const select = async (result) => {
    game.value = result;
    query.value = '';

    // Le champ disparait avec la selection : le focus ne doit pas se perdre.
    await nextTick();
    changeButton.value?.$el.focus();
};

const change = async () => {
    game.value = null;

    await nextTick();
    input.value?.focus();
};

const move = (step) => {
    if (results.value.length === 0) {
        return;
    }

    expanded.value = true;
    activeIndex.value =
        (activeIndex.value + step + results.value.length) %
        results.value.length;
};

const confirmActive = () => {
    if (expanded.value && results.value[activeIndex.value]) {
        select(results.value[activeIndex.value]);
    }
};

onBeforeUnmount(cancelSearch);
</script>

<template>
    <div v-if="game">
        <p class="block text-sm font-medium text-gg-soft">Jeu du catalogue</p>
        <div
            class="mt-1 flex min-h-11 items-center justify-between gap-3 rounded-md border border-gg-border bg-gg-raised py-1 pe-1 ps-3"
        >
            <span class="min-w-0 break-words text-sm text-gg-ink">
                {{ game.name }}
            </span>
            <SecondaryButton ref="changeButton" @click="change">
                Changer
            </SecondaryButton>
        </div>
    </div>

    <div v-else class="relative">
        <InputLabel :for="id" value="Jeu du catalogue" />

        <TextInput
            :id="id"
            ref="input"
            v-model="query"
            type="text"
            class="mt-1 block w-full"
            :error="error"
            role="combobox"
            autocomplete="off"
            placeholder="Saisissez au moins 2 caractères"
            aria-autocomplete="list"
            :aria-controls="listboxId"
            :aria-expanded="expanded"
            :aria-activedescendant="activeId"
            @keydown.down.prevent="move(1)"
            @keydown.up.prevent="move(-1)"
            @keydown.enter.prevent="confirmActive"
            @keydown.esc.stop.prevent="expanded = false"
            @blur="expanded = false"
        />

        <ul
            v-show="expanded"
            :id="listboxId"
            role="listbox"
            aria-label="Jeux trouvés"
            class="absolute z-10 mt-1 max-h-64 w-full overflow-y-auto rounded-md border border-gg-border bg-gg-raised py-1"
        >
            <li
                v-for="(result, index) in results"
                :id="optionId(index)"
                :key="result.id"
                role="option"
                :aria-selected="index === activeIndex"
                class="flex min-h-11 cursor-pointer items-center break-words px-3 py-2 text-sm text-gg-ink"
                :class="{ 'bg-gg-border': index === activeIndex }"
                @mousedown.prevent="select(result)"
                @mouseenter="activeIndex = index"
            >
                {{ result.name }}
            </li>
        </ul>

        <p role="status" class="mt-1 min-h-5 text-sm text-gg-soft">
            {{ statusMessage }}
        </p>

        <InputError :field-id="id" :message="error" />
    </div>
</template>
