<template>
    <Head title="Catalogue des jeux" />

    <main class="min-h-screen w-full bg-[#111217] py-10 text-white">
        <div class="mx-auto max-w-screen-2xl px-4">
            <div :inert="panelOpen">
                <h1 class="mb-6 text-3xl font-bold">Catalogue des jeux</h1>

                <FlashMessages class="mb-6" />
            </div>

            <div class="lg:grid lg:grid-cols-[16rem_minmax(0,1fr)] lg:items-start lg:gap-8">
                <!-- Une seule liste de filtres : colonne à partir de 1024 px, panneau
                     modal en dessous. Le panneau garde le focus tant qu'il est ouvert. -->
                <aside
                    id="filtres-catalogue"
                    ref="panel"
                    aria-labelledby="filtres-titre"
                    :role="panelOpen ? 'dialog' : undefined"
                    :aria-modal="panelOpen ? 'true' : undefined"
                    :class="panelOpen
                        ? 'fixed inset-0 z-40 flex flex-col bg-gg-bg'
                        : 'hidden lg:block'"
                    @keydown="onPanelKeydown"
                >
                    <div
                        class="space-y-6"
                        :class="panelOpen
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

                        <form role="search" @submit.prevent="apply()">
                            <FormField
                                id="recherche-jeu"
                                ref="searchField"
                                v-model="form.search"
                                label="Rechercher un jeu"
                                type="search"
                                autocomplete="off"
                                maxlength="255"
                                @input="scheduleSearch"
                            />
                            <button
                                v-if="form.search !== ''"
                                type="button"
                                class="gg-link mt-1"
                                @click="clearSearch"
                            >
                                Effacer
                                <span class="sr-only">la recherche</span>
                            </button>
                        </form>

                        <fieldset v-if="genres.length > 0">
                            <legend class="text-sm font-medium text-gg-soft">Genres</legend>

                            <ul id="liste-genres" class="mt-2 space-y-1">
                                <li v-for="(genre, index) in visibleGenres" :key="genre.slug">
                                    <label
                                        :for="`genre-${genre.slug}`"
                                        class="flex min-h-11 cursor-pointer items-center gap-3 text-sm text-gg-ink"
                                    >
                                        <Checkbox
                                            :id="`genre-${genre.slug}`"
                                            :ref="(el) => setGenreRef(index, el)"
                                            :checked="form.genres"
                                            :value="genre.slug"
                                            @update:checked="(value) => update('genres', value)"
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

                        <fieldset>
                            <legend class="text-sm font-medium text-gg-soft">Prix le plus bas</legend>

                            <div class="mt-2 grid grid-cols-2 gap-3">
                                <FormField
                                    id="prix-min"
                                    v-model="form.price_min"
                                    label="Prix min (€)"
                                    type="number"
                                    inputmode="decimal"
                                    min="0"
                                    max="9999.99"
                                    step="0.01"
                                    :placeholder="pricePlaceholder(price_bounds?.min, Math.floor)"
                                    :error="priceErrors.price_min"
                                    @keydown.enter.prevent="apply('price_min')"
                                    @change="apply('price_min')"
                                />
                                <FormField
                                    id="prix-max"
                                    v-model="form.price_max"
                                    label="Prix max (€)"
                                    type="number"
                                    inputmode="decimal"
                                    min="0"
                                    max="9999.99"
                                    step="0.01"
                                    :placeholder="pricePlaceholder(price_bounds?.max, Math.ceil)"
                                    :error="priceErrors.price_max"
                                    @keydown.enter.prevent="apply('price_max')"
                                    @change="apply('price_max')"
                                />
                            </div>
                        </fieldset>

                        <fieldset class="space-y-1">
                            <legend class="sr-only">Disponibilité et réduction</legend>

                            <label for="en-stock" class="flex min-h-11 cursor-pointer items-center gap-3 text-sm text-gg-ink">
                                <Checkbox
                                    id="en-stock"
                                    :checked="form.in_stock"
                                    @update:checked="(value) => update('in_stock', value)"
                                />
                                En stock uniquement
                            </label>

                            <label
                                v-if="can_filter_discount"
                                for="en-reduction"
                                class="flex min-h-11 cursor-pointer items-center gap-3 text-sm text-gg-ink"
                            >
                                <Checkbox
                                    id="en-reduction"
                                    :checked="form.discounted"
                                    @update:checked="(value) => update('discounted', value)"
                                />
                                En réduction
                            </label>
                        </fieldset>

                        <button
                            v-if="hasActiveFilters"
                            type="button"
                            class="gg-btn-secondary w-full"
                            @click="reset"
                        >
                            Réinitialiser les filtres
                        </button>
                    </div>

                    <div
                        v-if="panelOpen"
                        class="border-t border-gg-border bg-gg-surface px-4 py-3"
                    >
                        <button type="button" class="gg-btn-primary w-full" @click="closePanel">
                            Voir les résultats
                        </button>
                    </div>
                </aside>

                <section :inert="panelOpen" aria-label="Résultats" class="min-w-0">
                    <div class="mb-4 flex flex-wrap items-end justify-between gap-3">
                        <div class="flex items-center gap-3">
                            <button
                                ref="openButton"
                                type="button"
                                class="gg-btn-secondary lg:hidden"
                                aria-controls="filtres-catalogue"
                                :aria-expanded="panelOpen ? 'true' : 'false'"
                                @click="openPanel"
                            >
                                Filtres ({{ activeFiltersCount }})
                            </button>

                            <p id="resultats-resume" class="text-sm font-medium text-gg-soft">
                                {{ loading ? 'Chargement…' : countLabel }}
                            </p>
                        </div>

                        <div class="flex items-center gap-2">
                            <InputLabel for="tri" value="Trier par" class="whitespace-nowrap" />
                            <SelectInput
                                id="tri"
                                class="w-48"
                                :model-value="form.sort"
                                :options="sortOptions"
                                @update:model-value="(value) => update('sort', value)"
                            />
                        </div>
                    </div>

                    <div
                        class="transition-opacity"
                        :class="{ 'opacity-60': loading }"
                        :aria-busy="loading ? 'true' : 'false'"
                    >
                        <EmptyState
                            v-if="games.data.length === 0"
                            :title="emptyTitle"
                        >
                            <button
                                v-if="hasActiveFilters"
                                type="button"
                                class="gg-btn-secondary"
                                @click="reset"
                            >
                                Réinitialiser les filtres
                            </button>
                            <Link
                                v-else-if="total > 0 && games.first_page_url"
                                :href="games.first_page_url"
                                class="gg-link"
                            >
                                Revenir à la première page
                            </Link>
                        </EmptyState>

                        <div v-else class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
                            <article
                                v-for="game in games.data"
                                :key="game.id"
                                class="overflow-hidden rounded-xl border border-white/5 bg-[#171923] shadow-lg transition hover:-translate-y-1 hover:shadow-2xl"
                            >
                                <div class="relative flex aspect-[4/3] items-end bg-gradient-to-br from-slate-700 to-slate-950">
                                    <img
                                        v-if="game.image"
                                        :src="game.image"
                                        :alt="`Couverture de ${game.name}`"
                                        loading="lazy"
                                        class="absolute inset-0 h-full w-full object-cover"
                                    />
                                    <div class="absolute inset-0 bg-gradient-to-t from-black/80 via-black/10 to-transparent" />
                                    <span
                                        v-if="discountPercent(game) !== null"
                                        class="absolute right-2 top-2 rounded bg-orange-400 px-2 py-1 text-xs font-bold text-black"
                                    >
                                        <span aria-hidden="true">{{ discountBadge(game) }}</span>
                                        <span class="sr-only">{{ discountSpoken(game) }}</span>
                                    </span>
                                    <h2 class="relative z-10 line-clamp-2 px-3 pb-3 text-lg font-bold leading-tight">
                                        {{ game.name }}
                                    </h2>
                                </div>

                                <div class="p-3">
                                    <p class="truncate text-xs text-slate-400">
                                        {{ game.types?.map((type) => type.name).join(', ') || 'Jeu vidéo' }} · Steam
                                    </p>
                                    <p class="mt-2 text-xs text-slate-400">
                                        {{ game.available_keys_count }} {{ game.available_keys_count === 1 ? 'offre' : 'offres' }}
                                    </p>
                                    <!-- Le prix CheapShark n'est barré que s'il est battu : sinon, un
                                         prix barré plus bas que le prix affiché tromperait l'acheteur. -->
                                    <div class="mt-2 flex items-baseline justify-between gap-2">
                                        <span
                                            v-if="discountPercent(game) !== null"
                                            class="text-xs text-slate-400 line-through"
                                        >
                                            <span class="sr-only">Prix du marché : </span>
                                            {{ formatCurrency(game.initial_price) }}
                                        </span>
                                        <span v-else />

                                        <span
                                            v-if="hasPrice(game.lowest_key_price)"
                                            class="text-lg font-extrabold text-lime-400"
                                        >
                                            <span class="sr-only">À partir de </span>
                                            {{ formatCurrency(game.lowest_key_price) }}
                                        </span>
                                        <span v-else class="text-right text-sm text-slate-400">
                                            Aucune offre
                                        </span>
                                    </div>
                                </div>
                            </article>
                        </div>

                        <Pagination class="mt-8 justify-center" :paginator="games" />
                    </div>
                </section>
            </div>
        </div>

        <!-- Hors des zones inertes : le panneau mobile ouvert doit être entendu.
             Vide au chargement, la zone n'annonce que les changements. -->
        <p class="sr-only" aria-live="polite">{{ announcement }}</p>
    </main>
</template>

<script setup>
import EmptyState from '@/Components/Account/EmptyState.vue';
import FlashMessages from '@/Components/Account/FlashMessages.vue';
import Pagination from '@/Components/Account/Pagination.vue';
import SelectInput from '@/Components/Account/SelectInput.vue';
import Checkbox from '@/Components/Checkbox.vue';
import FormField from '@/Components/FormField.vue';
import InputLabel from '@/Components/InputLabel.vue';
import { formatCurrency, formatNumber } from '@/utils/format';
import { visitWithFilters } from '@/utils/visit';
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, nextTick, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue';

const props = defineProps({
    games: {
        type: Object,
        default: () => ({ data: [] }),
    },
    filters: {
        type: Object,
        default: () => ({}),
    },
    genres: {
        type: Array,
        default: () => [],
    },
    can_filter_discount: {
        type: Boolean,
        default: false,
    },
    price_bounds: {
        type: Object,
        default: () => ({ min: null, max: null }),
    },
});

const SEARCH_DELAY = 400;
const GENRES_SHOWN = 8;
const PRICE_MAX = 9999.99;
const PRICE_MESSAGE = 'Le prix doit être un nombre de 0 à 9 999,99 €, avec deux décimales au plus.';
const PRICE_ORDER_MESSAGE = 'Le prix minimum doit être inférieur ou égal au prix maximum.';

const SORTS = [
    { value: '', label: 'Par défaut', spoken: null },
    { value: 'name_asc', label: 'Nom (A → Z)', spoken: 'par nom, de A à Z' },
    { value: 'name_desc', label: 'Nom (Z → A)', spoken: 'par nom, de Z à A' },
    { value: 'price_asc', label: 'Prix croissant', spoken: 'par prix croissant' },
    { value: 'price_desc', label: 'Prix décroissant', spoken: 'par prix décroissant' },
    { value: 'discount_desc', label: 'Meilleure réduction', spoken: 'par meilleure réduction', discount: true },
    { value: 'newest', label: 'Nouveautés', spoken: 'par nouveautés' },
];

const sortOptions = computed(() =>
    SORTS.filter((sort) => !sort.discount || props.can_filter_discount),
);

/* --- État du formulaire ------------------------------------------------ */

const fromFilters = (filters) => ({
    search: filters.search ?? '',
    genres: [...(filters.genres ?? [])],
    price_min: filters.price_min ?? '',
    price_max: filters.price_max ?? '',
    in_stock: Boolean(filters.in_stock),
    discounted: Boolean(filters.discounted),
    sort: filters.sort ?? '',
});

const form = reactive(fromFilters(props.filters));
const priceErrors = reactive({ price_min: null, price_max: null });

/** Paramètres d'URL d'un état : les valeurs vides sont retirées par `visitWithFilters`. */
const toQuery = (state) => ({
    search: state.search.trim() || null,
    genres: state.genres.length > 0 ? [...state.genres] : null,
    price_min: state.price_min === '' ? null : Number(state.price_min),
    price_max: state.price_max === '' ? null : Number(state.price_max),
    // `false` partirait en « in_stock=false », refusé par le serveur.
    in_stock: state.in_stock ? 1 : null,
    discounted: state.discounted && props.can_filter_discount ? 1 : null,
    sort: state.sort || null,
});

const fingerprint = (query) =>
    JSON.stringify({ ...query, genres: query.genres ? [...query.genres].sort() : null });

const appliedQuery = () => toQuery(fromFilters(props.filters));

// Les filtres de la dernière visite lancée d'ici. Une réponse qui ne leur
// correspond pas (bouton Précédent, lien partagé) remplace le formulaire ;
// les autres le laissent tel quel, pour ne pas écraser une saisie en cours.
let sent = fingerprint(appliedQuery());
let searchTimer = null;

watch(
    () => props.filters,
    (filters) => {
        const incoming = fingerprint(toQuery(fromFilters(filters)));

        if (incoming !== sent) {
            clearTimeout(searchTimer);
            Object.assign(form, fromFilters(filters));
            priceErrors.price_min = null;
            priceErrors.price_max = null;
        }

        sent = incoming;
    },
);

/* --- Prix ---------------------------------------------------------------- */

const priceInvalid = (id, value) => {
    if (document.getElementById(id)?.validity.badInput) {
        return true;
    }

    if (value === '') {
        return false;
    }

    const number = Number(value);

    return !Number.isFinite(number)
        || number < 0
        || number > PRICE_MAX
        || Math.round(number * 100) !== Number((number * 100).toFixed(6));
};

/** Vrai si les prix saisis peuvent partir. Sinon, l'erreur s'affiche au champ. */
const validatePrices = (source) => {
    priceErrors.price_min = priceInvalid('prix-min', form.price_min) ? PRICE_MESSAGE : null;
    priceErrors.price_max = priceInvalid('prix-max', form.price_max) ? PRICE_MESSAGE : null;

    if (!priceErrors.price_min && !priceErrors.price_max
        && form.price_min !== '' && form.price_max !== ''
        && Number(form.price_min) > Number(form.price_max)) {
        priceErrors[source === 'price_max' ? 'price_max' : 'price_min'] = PRICE_ORDER_MESSAGE;
    }

    return !priceErrors.price_min && !priceErrors.price_max;
};

const pricePlaceholder = (bound, round) =>
    bound === null || bound === undefined ? undefined : `ex. ${round(bound)}`;

/* --- Visites ------------------------------------------------------------- */

/**
 * Envoie les filtres du formulaire. Les visites ordinaires d'Inertia annulent
 * la précédente : la page reflète toujours le dernier choix.
 */
const apply = (source = null) => {
    clearTimeout(searchTimer);

    const query = toQuery(form);

    if (!validatePrices(source)) {
        // Un prix invalide ne part pas, les autres filtres si.
        if (source === 'price_min' || source === 'price_max') {
            return;
        }

        const applied = appliedQuery();
        query.price_min = applied.price_min;
        query.price_max = applied.price_max;
    }

    const next = fingerprint(query);

    // Déjà demandé : `Entrée` puis la sortie du champ ne partent qu'une fois.
    if (next === sent) {
        return;
    }

    sent = next;
    visitWithFilters('games.index', query);
};

const update = (field, value) => {
    form[field] = value;
    apply(field);
};

const scheduleSearch = () => {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(() => apply('search'), SEARCH_DELAY);
};

const searchField = ref(null);

const clearSearch = () => {
    form.search = '';
    apply('search');
    searchField.value?.focus();
};

const reset = () => {
    Object.assign(form, fromFilters({}));
    priceErrors.price_min = null;
    priceErrors.price_max = null;
    clearTimeout(searchTimer);
    sent = fingerprint(toQuery(form));

    visitWithFilters('games.index', {}, {
        // Le bouton disparaît avec les filtres : le focus repart du début.
        onSuccess: () => nextTick(() => {
            if (!document.activeElement || document.activeElement === document.body) {
                searchField.value?.focus();
            }
        }),
    });
};

/* --- Chargement et annonces ---------------------------------------------- */

const loading = ref(false);
let currentVisit = null;

const stopListening = [
    router.on('start', (event) => {
        currentVisit = event.detail.visit;
        loading.value = true;
    }),
    // Une visite annulée finit aussi : seule la dernière éteint le chargement.
    router.on('finish', (event) => {
        if (event.detail.visit === currentVisit) {
            loading.value = false;
        }
    }),
];

const total = computed(() => props.games.total ?? props.games.data.length);

const countLabel = computed(() => {
    if (total.value === 0) {
        return 'Aucun jeu';
    }

    return `${formatNumber(total.value)} ${total.value === 1 ? 'jeu' : 'jeux'}`;
});

const hasActiveFilters = computed(() => {
    const query = appliedQuery();

    return Object.values(query).some((value) => value !== null);
});

// Le tri n'est pas un filtre : il ne compte pas dans « Filtres (n) ».
const activeFiltersCount = computed(() => {
    const query = appliedQuery();

    return (query.search ? 1 : 0)
        + (query.genres?.length ?? 0)
        + (query.price_min !== null || query.price_max !== null ? 1 : 0)
        + (query.in_stock ? 1 : 0)
        + (query.discounted ? 1 : 0);
});

const emptyTitle = computed(() => {
    if (total.value > 0) {
        return 'Aucun jeu sur cette page.';
    }

    return hasActiveFilters.value
        ? 'Aucun jeu ne correspond à ces filtres.'
        : 'Aucun jeu dans le catalogue pour le moment.';
});

const summarySentence = computed(() => {
    if (total.value === 0) {
        return emptyTitle.value;
    }

    const sort = SORTS.find(({ value }) => value === (props.filters.sort ?? ''));
    const sorted = sort?.spoken
        ? `, ${total.value === 1 ? 'trié' : 'triés'} ${sort.spoken}`
        : '';
    const page = props.games.last_page > 1
        ? `, page ${props.games.current_page} sur ${props.games.last_page}`
        : '';

    return `${countLabel.value}${sorted}${page}.`;
});

const announcement = ref('');

watch(
    () => props.games,
    async () => {
        // Vidée d'abord : une phrase identique à la précédente est relue.
        announcement.value = '';
        await nextTick();
        announcement.value = summarySentence.value;
    },
);

/* --- Genres --------------------------------------------------------------- */

const allGenresShown = ref(
    props.genres.findIndex(({ slug }) => form.genres.includes(slug)) >= GENRES_SHOWN,
);

const visibleGenres = computed(() =>
    allGenresShown.value ? props.genres : props.genres.slice(0, GENRES_SHOWN),
);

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

/* --- Panneau mobile ------------------------------------------------------- */

const panelOpen = ref(false);
const panel = ref(null);
const panelTitle = ref(null);
const openButton = ref(null);

const openPanel = async () => {
    panelOpen.value = true;
    document.body.style.overflow = 'hidden';
    await nextTick();
    panelTitle.value?.focus();
};

const closePanel = async ({ restoreFocus = true } = {}) => {
    if (!panelOpen.value) {
        return;
    }

    panelOpen.value = false;
    document.body.style.overflow = '';

    if (restoreFocus) {
        await nextTick();
        openButton.value?.focus();
    }
};

const FOCUSABLE = 'a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])';

const onPanelKeydown = (event) => {
    if (!panelOpen.value) {
        return;
    }

    if (event.key === 'Escape') {
        // Empêche aussi le champ de recherche de se vider.
        event.preventDefault();
        closePanel();

        return;
    }

    if (event.key !== 'Tab') {
        return;
    }

    const focusable = [...panel.value.querySelectorAll(FOCUSABLE)]
        .filter((el) => el.getClientRects().length > 0);
    const first = focusable[0];
    const last = focusable[focusable.length - 1];
    const active = document.activeElement;

    if (event.shiftKey && (active === first || active === panelTitle.value)) {
        event.preventDefault();
        last?.focus();
    } else if (!event.shiftKey && active === last) {
        event.preventDefault();
        first?.focus();
    }
};

// Passé à 1024 px, les filtres redeviennent une colonne : le panneau se ferme.
const desktop = typeof window === 'undefined' ? null : window.matchMedia('(min-width: 1024px)');
const onDesktopChange = (event) => {
    if (event.matches) {
        closePanel({ restoreFocus: false });
    }
};

onMounted(() => desktop?.addEventListener('change', onDesktopChange));

onBeforeUnmount(() => {
    clearTimeout(searchTimer);
    stopListening.forEach((stop) => stop());
    desktop?.removeEventListener('change', onDesktopChange);
    document.body.style.overflow = '';
});

/* --- Cartes --------------------------------------------------------------- */

function hasPrice(price) {
    return price !== null && price !== undefined;
}

/**
 * Réduction par rapport au prix CheapShark, dès qu'une offre le bat : la même
 * règle que le filtre « En réduction ». Arrondie à l'entier inférieur, pour ne
 * jamais annoncer plus que la réduction réelle ; 0 veut dire moins de 1 %.
 */
function discountPercent(game) {
    if (!hasPrice(game.initial_price) || !hasPrice(game.lowest_key_price)) {
        return null;
    }

    const initialPrice = Number(game.initial_price);
    const lowestPrice = Number(game.lowest_key_price);

    if (!Number.isFinite(initialPrice) || !Number.isFinite(lowestPrice) || initialPrice <= lowestPrice) {
        return null;
    }

    return Math.floor(((initialPrice - lowestPrice) / initialPrice) * 100);
}

function discountBadge(game) {
    const percent = discountPercent(game);

    return percent >= 1 ? `-${percent} %` : '< 1 %';
}

function discountSpoken(game) {
    const percent = discountPercent(game);

    return percent >= 1 ? `Réduction de ${percent} %` : 'Réduction de moins de 1 %';
}
</script>
