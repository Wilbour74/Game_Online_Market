<script setup>
import Checkbox from '@/Components/Checkbox.vue';
import FormField from '@/Components/FormField.vue';
import { useFocusTrap } from '@/composables/useFocusTrap';
import { computed, nextTick, ref } from 'vue';

/*
 * Panneau des filtres du catalogue : colonne à partir de 1024 px, panneau
 * modal en dessous (`open`). L'état du formulaire reste à la page, qui seule
 * lance les visites : ce composant affiche `form` et signale chaque action.
 */
const props = defineProps({
    form: {
        type: Object,
        required: true,
    },
    genres: {
        type: Array,
        default: () => [],
    },
    // Liste fermée du serveur : `[{ value, label }]`.
    launchers: {
        type: Array,
        default: () => [],
    },
    canFilterDiscount: {
        type: Boolean,
        default: false,
    },
    priceBounds: {
        type: Object,
        default: () => ({ min: null, max: null }),
    },
    priceErrors: {
        type: Object,
        required: true,
    },
    hasActiveFilters: {
        type: Boolean,
        default: false,
    },
    open: {
        type: Boolean,
        default: false,
    },
});

const emit = defineEmits([
    // Valeur saisie, sans visite : `set(champ, valeur)`.
    'set',
    // Valeur choisie, appliquée tout de suite : `update(champ, valeur)`.
    'update',
    // Envoie le formulaire tel quel : `apply(source)`.
    'apply',
    'search-input',
    'clear-search',
    'reset',
    'close',
]);

const GENRES_SHOWN = 8;
// Limite du serveur (`CatalogRequest::MAX_GENRES`) : au-delà, la requête
// serait refusée et tous les filtres perdus.
const MAX_GENRES = 20;
const GENRES_LIMIT_ID = 'genres-limite';

/* --- Genres --------------------------------------------------------------- */

// Déplié d'office si un genre coché est hors des premiers : sinon il serait caché.
const allGenresShown = ref(
    props.genres.some(({ slug }, index) => index >= GENRES_SHOWN && props.form.genres.includes(slug)),
);

const visibleGenres = computed(() =>
    allGenresShown.value ? props.genres : props.genres.slice(0, GENRES_SHOWN),
);

const genresLimitReached = computed(() => props.form.genres.length >= MAX_GENRES);

const genreDisabled = (slug) => genresLimitReached.value && !props.form.genres.includes(slug);

const genreRefs = [];
const setGenreRef = (index, el) => {
    genreRefs[index] = el?.$el ?? el;
};

const toggleGenres = async () => {
    allGenresShown.value = !allGenresShown.value;

    // Les genres dévoilés précèdent le bouton : le focus va au premier.
    if (allGenresShown.value) {
        await nextTick();
        genreRefs[GENRES_SHOWN]?.focus();
    }
};

/* --- Prix ---------------------------------------------------------------- */

// Appliqués à `Entrée` ou à la sortie du champ seulement : `change` partirait à
// chaque cran des flèches (ou de ↑/↓) d'un champ numérique.

const pricePlaceholder = (bound, round) =>
    bound === null || bound === undefined ? undefined : `ex. ${round(bound)}`;

const priceFields = { price_min: ref(null), price_max: ref(null) };
const priceMinField = priceFields.price_min;
const priceMaxField = priceFields.price_max;

/* --- Focus ---------------------------------------------------------------- */

const panel = ref(null);
const panelTitle = ref(null);
const searchField = ref(null);

const onPanelKeydown = useFocusTrap(panel, {
    active: () => props.open,
    start: panelTitle,
    onEscape: () => emit('close'),
});

defineExpose({
    focusSearch: () => searchField.value?.focus(),
    focusTitle: () => panelTitle.value?.focus(),
    priceValidity: (field) => priceFields[field]?.value?.validity() ?? null,
});
</script>

<template>
    <!-- `div` et non `aside` : `aside` n'admet pas le rôle `dialog` du panneau mobile. -->
    <div
        id="filtres-catalogue"
        ref="panel"
        aria-labelledby="filtres-titre"
        :role="open ? 'dialog' : 'region'"
        :aria-modal="open ? 'true' : undefined"
        :class="open
            ? 'fixed inset-0 z-40 flex flex-col bg-gg-bg'
            : 'hidden lg:block'"
        @keydown="onPanelKeydown"
    >
        <div
            class="space-y-6"
            :class="open
                ? 'flex-1 overflow-y-auto px-4 py-6'
                : 'rounded-xl border border-white/5 bg-[#171923] p-4'"
        >
            <h2
                id="filtres-titre"
                ref="panelTitle"
                tabindex="-1"
                class="text-lg font-bold focus:outline-none"
            >
                Filtres
            </h2>

            <form role="search" @submit.prevent="emit('apply', null)">
                <FormField
                    id="recherche-jeu"
                    ref="searchField"
                    :model-value="form.search"
                    label="Rechercher un jeu"
                    type="search"
                    autocomplete="off"
                    maxlength="255"
                    @update:model-value="(value) => emit('set', 'search', value)"
                    @input="emit('search-input')"
                />
                <button
                    v-if="form.search !== ''"
                    type="button"
                    class="gg-link mt-1"
                    @click="emit('clear-search')"
                >
                    Effacer
                    <span class="sr-only">la recherche</span>
                </button>
            </form>

            <fieldset v-if="genres.length > 0">
                <legend class="text-sm font-medium text-gg-soft">Genres</legend>

                <p
                    v-if="genresLimitReached"
                    :id="GENRES_LIMIT_ID"
                    class="mt-2 text-sm text-gg-soft"
                >
                    20 genres au plus : décochez-en un pour en choisir un autre.
                </p>

                <ul id="liste-genres" class="mt-2 space-y-1">
                    <li v-for="(genre, index) in visibleGenres" :key="genre.slug">
                        <label
                            :for="`genre-${genre.slug}`"
                            class="flex min-h-11 items-center gap-3 text-sm"
                            :class="genreDisabled(genre.slug) ? 'cursor-not-allowed text-gg-faint' : 'cursor-pointer text-gg-ink'"
                        >
                            <Checkbox
                                :id="`genre-${genre.slug}`"
                                :ref="(el) => setGenreRef(index, el)"
                                :checked="form.genres"
                                :value="genre.slug"
                                :disabled="genreDisabled(genre.slug)"
                                :aria-describedby="genresLimitReached ? GENRES_LIMIT_ID : undefined"
                                @update:checked="(value) => emit('update', 'genres', value)"
                            />
                            {{ genre.name }}
                        </label>
                    </li>
                </ul>

                <button
                    v-if="genres.length > GENRES_SHOWN"
                    type="button"
                    class="gg-link"
                    aria-controls="liste-genres"
                    :aria-expanded="allGenresShown ? 'true' : 'false'"
                    @click="toggleGenres"
                >
                    {{ allGenresShown ? 'Voir moins de genres' : `Voir tous les genres (${genres.length})` }}
                </button>
            </fieldset>

            <fieldset v-if="launchers.length > 0">
                <legend class="text-sm font-medium text-gg-soft">Launcher d'activation</legend>

                <ul class="mt-2 space-y-1">
                    <li v-for="launcher in launchers" :key="launcher.value">
                        <label
                            :for="`launcher-${launcher.value}`"
                            class="flex min-h-11 cursor-pointer items-center gap-3 text-sm text-gg-ink"
                        >
                            <Checkbox
                                :id="`launcher-${launcher.value}`"
                                :checked="form.launchers"
                                :value="launcher.value"
                                @update:checked="(value) => emit('update', 'launchers', value)"
                            />
                            {{ launcher.label }}
                        </label>
                    </li>
                </ul>
                <p class="mt-1 text-xs text-gg-soft">Seulement les jeux avec une clé en vente sur ces launchers</p>
            </fieldset>

            <fieldset>
                <legend class="text-sm font-medium text-gg-soft">Prix le plus bas</legend>

                <div class="mt-2 grid grid-cols-2 gap-3">
                    <FormField
                        id="prix-min"
                        ref="priceMinField"
                        :model-value="form.price_min"
                        label="Prix min (€)"
                        type="number"
                        inputmode="decimal"
                        min="0"
                        max="9999.99"
                        step="0.01"
                        :placeholder="pricePlaceholder(priceBounds?.min, Math.floor)"
                        :error="priceErrors.price_min"
                        @update:model-value="(value) => emit('set', 'price_min', value)"
                        @keydown.enter.prevent="emit('apply', 'price_min')"
                        @blur="emit('apply', 'price_min')"
                    />
                    <FormField
                        id="prix-max"
                        ref="priceMaxField"
                        :model-value="form.price_max"
                        label="Prix max (€)"
                        type="number"
                        inputmode="decimal"
                        min="0"
                        max="9999.99"
                        step="0.01"
                        :placeholder="pricePlaceholder(priceBounds?.max, Math.ceil)"
                        :error="priceErrors.price_max"
                        @update:model-value="(value) => emit('set', 'price_max', value)"
                        @keydown.enter.prevent="emit('apply', 'price_max')"
                        @blur="emit('apply', 'price_max')"
                    />
                </div>
            </fieldset>

            <fieldset class="space-y-1">
                <legend class="sr-only">Disponibilité et réduction</legend>

                <label for="en-stock" class="flex min-h-11 cursor-pointer items-center gap-3 text-sm text-gg-ink">
                    <Checkbox
                        id="en-stock"
                        :checked="form.in_stock"
                        @update:checked="(value) => emit('update', 'in_stock', value)"
                    />
                    En stock uniquement
                </label>

                <label
                    v-if="canFilterDiscount"
                    for="en-reduction"
                    class="flex min-h-11 cursor-pointer items-center gap-3 text-sm text-gg-ink"
                >
                    <Checkbox
                        id="en-reduction"
                        :checked="form.discounted"
                        @update:checked="(value) => emit('update', 'discounted', value)"
                    />
                    En réduction
                </label>
            </fieldset>

            <button
                v-if="hasActiveFilters"
                type="button"
                class="gg-btn-secondary w-full"
                @click="emit('reset')"
            >
                Réinitialiser les filtres
            </button>
        </div>

        <div
            v-if="open"
            class="border-t border-gg-border bg-gg-surface px-4 py-3"
        >
            <button type="button" class="gg-btn-primary w-full" @click="emit('close')">
                Voir les résultats
            </button>
        </div>
    </div>
</template>
