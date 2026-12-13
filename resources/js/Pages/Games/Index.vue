<template>
    <Head title="Catalogue des jeux" />
    <PublicNavbar />

    <main class="min-h-screen w-full bg-[#111217] py-10 text-white">
        <div class="mx-auto max-w-screen-2xl px-4">
            <div :inert="panelOpen">
                <h1 class="mb-6 text-3xl font-bold">Catalogue des jeux</h1>

                <FlashMessages class="mb-6" />

                <!-- Bandeau : accès au tirage « Surprends-moi ». -->
                <section
                    aria-labelledby="bandeau-surprise"
                    class="mb-6 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-lime-400/30 bg-lime-400/10 px-4 py-3"
                >
                    <div>
                        <h2 id="bandeau-surprise" class="font-gg-display text-lg font-semibold">
                            Pas d’idée de jeu ?
                        </h2>
                        <p class="text-sm text-gg-soft">
                            Tire un jeu au hasard parmi ceux qui sont en vente.
                        </p>
                    </div>
                    <Link :href="route('surprise.index')" class="gg-btn-primary">Surprends-moi</Link>
                </section>

                <!-- Bandeau : recommandation d'après l'activité, comptes connectés seulement. -->
                <section
                    v-if="isAuthenticated"
                    aria-labelledby="bandeau-recommandation"
                    class="mb-6 rounded-xl border border-gg-border bg-gg-surface px-4 py-3"
                >
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <div>
                            <h2 id="bandeau-recommandation" class="font-gg-display text-lg font-semibold">
                                Des jeux choisis pour toi
                            </h2>
                            <p class="text-sm text-gg-soft">
                                D’après les fiches que tu as ouvertes, les genres que tu explores et tes achats.
                            </p>
                        </div>
                        <button
                            type="button"
                            class="gg-btn-primary"
                            :disabled="smartLoading"
                            :aria-busy="smartLoading ? 'true' : 'false'"
                            @click="recommendFromActivity"
                        >
                            {{ smartLoading ? 'Analyse de ton activité…' : 'Recommandation intelligente' }}
                        </button>
                    </div>
                    <p v-if="smartMessage" class="mt-2 text-sm text-gg-soft" role="status">
                        {{ smartMessage }}
                    </p>
                </section>
            </div>

            <div class="lg:grid lg:grid-cols-[16rem_minmax(0,1fr)] lg:items-start lg:gap-8">
                <!-- Une seule liste de filtres : colonne à partir de 1024 px, panneau
                     modal en dessous. Le panneau garde le focus tant qu'il est ouvert. -->
                <CatalogFilters
                    ref="filtersPanel"
                    :form="form"
                    :genres="genres"
                    :launchers="launchers"
                    :can-filter-discount="can_filter_discount"
                    :price-bounds="price_bounds"
                    :price-errors="priceErrors"
                    :has-active-filters="hasActiveFilters"
                    :open="panelOpen"
                    @set="setField"
                    @update="update"
                    @apply="apply"
                    @search-input="scheduleSearch"
                    @clear-search="clearSearch"
                    @reset="reset"
                    @close="closePanel"
                />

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
                        v-if="filters.names?.length"
                        class="mb-4 rounded-lg border border-gg-border bg-gg-surface px-4 py-3"
                    >
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <p class="text-sm text-gg-ink">
                                {{ recommendationLabel }}
                            </p>
                            <button type="button" class="gg-btn-secondary" @click="clearRecommendations">
                                Voir tout le catalogue
                            </button>
                        </div>
                        <details v-if="recommendationSource === 'smart' && smartAnswer" class="mt-2 text-sm text-gg-soft">
                            <summary class="cursor-pointer text-gg-ink">Pourquoi ces jeux ?</summary>
                            <p class="mt-2 whitespace-pre-line">{{ smartAnswer }}</p>
                        </details>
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
                            <GameCard v-for="game in games.data" :key="game.id" :game="game" :launchers="filters.launchers ?? []" :service-fee="service_fee_enabled" />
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
    <GameAssistant @recommend="showRecommendations" />

    <SiteFooter />
</template>

<script setup>
import EmptyState from '@/Components/Account/EmptyState.vue';
import FlashMessages from '@/Components/Account/FlashMessages.vue';
import GameAssistant from '@/Components/Catalog/GameAssistant.vue';
import Pagination from '@/Components/Account/Pagination.vue';
import SelectInput from '@/Components/Account/SelectInput.vue';
import CatalogFilters from '@/Components/Catalog/CatalogFilters.vue';
import GameCard from '@/Components/Catalog/GameCard.vue';
import PublicNavbar from '@/Components/Catalog/PublicNavbar.vue';
import SiteFooter from '@/Components/Catalog/SiteFooter.vue';
import InputLabel from '@/Components/InputLabel.vue';
import { formatNumber } from '@/utils/format';
import { visitWithFilters } from '@/utils/visit';
import axios from 'axios';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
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
    launchers: {
        type: Array,
        default: () => [],
    },
    service_fee_enabled: {
        type: Boolean,
        default: false,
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
const PRICE_MAX = 9999.99;
const PRICE_MESSAGE = 'Le prix doit être un nombre de 0 à 9 999,99 €, avec deux décimales au plus.';
// Un champ numérique refuse la virgule dans certaines langues du navigateur :
// sa valeur arrive alors vide, avec `validity.badInput`.
const PRICE_INPUT_MESSAGE = 'Saisis un nombre avec un point pour les décimales, par exemple 12.50.';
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
    names: [...(filters.names ?? [])],
    launchers: [...(filters.launchers ?? [])],
    price_min: filters.price_min ?? '',
    price_max: filters.price_max ?? '',
    in_stock: Boolean(filters.in_stock),
    discounted: Boolean(filters.discounted),
    sort: filters.sort ?? '',
});

const form = reactive(fromFilters(props.filters));
const priceErrors = reactive({ price_min: null, price_max: null });

// Dernier champ de prix modifié : l'erreur « min > max » y reste, même quand
// un autre filtre relance la validation.
let lastPriceField = 'price_min';

/** Paramètres d'URL d'un état : les valeurs vides sont retirées par `visitWithFilters`. */
const toQuery = (state) => ({
    search: state.search.trim() || null,
    genres: state.genres.length > 0 ? [...state.genres] : null,
    names: state.names.length > 0 ? [...state.names] : null,
    launchers: state.launchers.length > 0 ? [...state.launchers] : null,
    price_min: state.price_min === '' ? null : Number(state.price_min),
    price_max: state.price_max === '' ? null : Number(state.price_max),
    // `false` partirait en « in_stock=false », refusé par le serveur.
    in_stock: state.in_stock ? 1 : null,
    discounted: state.discounted && props.can_filter_discount ? 1 : null,
    sort: state.sort || null,
});

const fingerprint = (query) =>
    JSON.stringify({
        ...query,
        genres: query.genres ? [...query.genres].sort() : null,
        names: query.names ? [...query.names].sort() : null,
        launchers: query.launchers ? [...query.launchers].sort() : null,
    });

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

const filtersPanel = ref(null);

/** Message d'erreur d'un prix saisi, ou null s'il est valide. */
const priceError = (field, value) => {
    if (filtersPanel.value?.priceValidity(field)?.badInput) {
        return PRICE_INPUT_MESSAGE;
    }

    if (value === '') {
        return null;
    }

    const number = Number(value);
    const invalid = !Number.isFinite(number)
        || number < 0
        || number > PRICE_MAX
        || Math.round(number * 100) !== Number((number * 100).toFixed(6));

    return invalid ? PRICE_MESSAGE : null;
};

/** Vrai si les prix saisis peuvent partir. Sinon, l'erreur s'affiche au champ. */
const validatePrices = (source) => {
    if (source === 'price_min' || source === 'price_max') {
        lastPriceField = source;
    }

    priceErrors.price_min = priceError('price_min', form.price_min);
    priceErrors.price_max = priceError('price_max', form.price_max);

    if (!priceErrors.price_min && !priceErrors.price_max
        && form.price_min !== '' && form.price_max !== ''
        && Number(form.price_min) > Number(form.price_max)) {
        priceErrors[lastPriceField] = PRICE_ORDER_MESSAGE;
    }

    return !priceErrors.price_min && !priceErrors.price_max;
};

/* --- Visites ------------------------------------------------------------- */

/**
 * Lance la visite et retient ses filtres dans `sent`. Si elle échoue (erreur,
 * exception réseau, réponse non Inertia), `sent` reprend les filtres affichés :
 * la même demande peut repartir. Inertia 2 n'a pas de rappel `onException` par
 * visite : une visite finie sans `onSuccess` en tient lieu. Une visite
 * interrompue par une plus récente ne touche à rien, `sent` a déjà changé.
 */
const send = (query, options = {}) => {
    const next = fingerprint(query);
    let succeeded = false;

    const forget = () => {
        if (sent === next) {
            sent = fingerprint(appliedQuery());
        }
    };

    sent = next;
    visitWithFilters('games.index', query, {
        ...options,
        onSuccess: (page) => {
            succeeded = true;
            options.onSuccess?.(page);
        },
        onError: forget,
        onFinish: () => {
            if (!succeeded) {
                forget();
            }
        },
    });
};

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

    send(query);
};

/** Saisie en cours (recherche, prix) : rien ne part avant `apply`. */
const setField = (field, value) => {
    form[field] = value;
};

const update = (field, value) => {
    form[field] = value;
    apply(field);
};

const scheduleSearch = () => {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(() => apply('search'), SEARCH_DELAY);
};

const clearSearch = () => {
    form.search = '';
    apply('search');
    filtersPanel.value?.focusSearch();
};

const reset = () => {
    Object.assign(form, fromFilters({}));
    priceErrors.price_min = null;
    priceErrors.price_max = null;
    clearTimeout(searchTimer);

    send(toQuery(form), {
        // Le bouton disparaît avec les filtres : le focus repart du début, la
        // recherche, ou le bouton « Filtres » si elle est masquée (moins de
        // 1024 px, panneau fermé).
        onSuccess: () => nextTick(() => {
            if (document.activeElement && document.activeElement !== document.body) {
                return;
            }

            if (!panelOpen.value && desktop && !desktop.matches) {
                openButton.value?.focus();
            } else {
                filtersPanel.value?.focusSearch();
            }
        }),
    });
};

/* --- Recommandations du conseiller ---------------------------------------- */

// Origine de la sélection affichée : le chat (`assistant`) ou le bouton de
// recommandation intelligente (`smart`). Inconnue après un rechargement.
const recommendationSource = ref(null);

const showRecommendations = (names, source = 'assistant') => {
    recommendationSource.value = source;
    Object.assign(form, fromFilters({}), { names: [...names], sort: 'name_asc' });
    priceErrors.price_min = null;
    priceErrors.price_max = null;
    clearTimeout(searchTimer);
    send(toQuery(form));
};

const clearRecommendations = () => {
    recommendationSource.value = null;
    update('names', []);
};

const recommendationLabel = computed(() => {
    const count = props.filters.names?.length ?? 0;
    const games = count === 1 ? 'Jeu recommandé' : 'Jeux recommandés';

    if (recommendationSource.value === 'smart') {
        return `Recommandation intelligente d’après ton activité : ${count === 1 ? 'jeu trié' : 'jeux triés'} par nom.`;
    }

    return recommendationSource.value === 'assistant'
        ? `${games} par le conseiller, ${count === 1 ? 'trié' : 'triés'} par nom.`
        : `${games}, ${count === 1 ? 'trié' : 'triés'} par nom.`;
});

/* --- Recommandation intelligente ------------------------------------------ */

const inertiaPage = usePage();
const isAuthenticated = computed(() => Boolean(inertiaPage.props.auth?.user));
const smartLoading = ref(false);
const smartMessage = ref('');
const smartAnswer = ref('');

/**
 * Le serveur lit l'activité du compte (fiches ouvertes, genres filtrés,
 * achats) et le modèle choisit des jeux : la page n'affiche plus qu'eux.
 */
const recommendFromActivity = async () => {
    if (smartLoading.value) {
        return;
    }

    smartLoading.value = true;
    smartMessage.value = '';

    try {
        const { data } = await axios.post(route('games.smart-recommendations'));
        smartAnswer.value = data.answer ?? '';
        showRecommendations(data.recommendations, 'smart');
    } catch (error) {
        smartMessage.value = error.response?.data?.message
            ?? 'La recommandation intelligente est indisponible. Réessaie dans un instant.';
    } finally {
        smartLoading.value = false;
    }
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
        + (query.names ? 1 : 0)
        + (query.launchers?.length ?? 0)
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

/* --- Panneau mobile ------------------------------------------------------- */

const panelOpen = ref(false);
const openButton = ref(null);

const openPanel = async () => {
    panelOpen.value = true;
    document.body.style.overflow = 'hidden';
    await nextTick();
    filtersPanel.value?.focusTitle();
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
</script>
