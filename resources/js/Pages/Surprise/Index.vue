<script setup>
import EmptyState from '@/Components/Account/EmptyState.vue';
import SelectInput from '@/Components/Account/SelectInput.vue';
import PublicNavbar from '@/Components/Catalog/PublicNavbar.vue';
import SiteFooter from '@/Components/Catalog/SiteFooter.vue';
import Checkbox from '@/Components/Checkbox.vue';
import InputLabel from '@/Components/InputLabel.vue';
import { useCartStore } from '@/stores/cart';
import { discountBadge, discountPercent, discountSpoken } from '@/utils/discount';
import { formatCurrency } from '@/utils/format';
import { Head, Link } from '@inertiajs/vue3';
import axios from 'axios';
import { computed, nextTick, onBeforeUnmount, reactive, ref } from 'vue';

const props = defineProps({
    genres: {
        type: Array,
        default: () => [],
    },
    budgets: {
        type: Array,
        default: () => [10, 20, 30],
    },
    launchers: {
        type: Array,
        default: () => [],
    },
    can_filter_discount: {
        type: Boolean,
        default: false,
    },
    reel: {
        type: Array,
        default: () => [],
    },
});

// Durée minimale de l'animation de défilement. Sans animation, le résultat
// s'affiche dès que le serveur répond.
const ROLL_DURATION = 1600;

// Cartes de la bande : un tour d'animation en compte au moins ce nombre, pour
// que la bande remplisse la fenêtre sans trou, même avec peu de jaquettes.
const MIN_REEL_CARDS = 5;

// Durée de défilement d'une carte : un tour de dix jaquettes dure 3 s, quelle
// que soit la taille de la bande.
const SECONDS_PER_CARD = 0.3;

const cart = useCartStore();

const form = reactive({
    genre: '',
    budget: '',
    launcher: '',
    discounted: false,
});

/** idle : rien tiré · rolling : animation · result : un jeu · empty : aucun jeu · error */
const status = ref('idle');
const game = ref(null);
const notice = ref('');
const cartError = ref('');
const message = ref('');
const announcement = ref('');
const stage = ref(null);

let rolls = 0;
let timer = null;

const genreOptions = computed(() => [
    { value: '', label: 'Tous les genres' },
    ...props.genres.map(({ slug, name }) => ({ value: slug, label: name })),
]);

const budgetOptions = computed(() => [
    { value: '', label: 'Aucun budget' },
    ...props.budgets.map((budget) => ({ value: String(budget), label: `${budget} € maximum` })),
]);

const launcherOptions = computed(() => [
    { value: '', label: 'Tous' },
    ...props.launchers,
]);

// Le prix du marché n'est barré que s'il est battu : la règle du catalogue.
const discount = computed(() =>
    game.value ? discountPercent(game.value.initial_price, game.value.lowest_key_price) : null,
);

// Un tirage est en cours (disabled, aria-busy) ; le défilement n'est montré
// que si l'animation est permise.
const busy = ref(false);
const rolling = computed(() => status.value === 'rolling');

// Un tour de bande : les jaquettes répétées jusqu'à `MIN_REEL_CARDS` cartes, ou
// des cartes vides sans jaquette. Le tour est affiché deux fois : la boucle
// d'animation est sans coupure.
const reelSet = computed(() => {
    const covers = props.reel.length > 0
        ? props.reel
        : Array.from({ length: MIN_REEL_CARDS }, (_, index) => ({ id: `empty-${index}`, image: null }));
    const repeats = Math.ceil(MIN_REEL_CARDS / covers.length);

    return Array.from({ length: repeats }, () => covers).flat();
});
const reelCards = computed(() => [...reelSet.value, ...reelSet.value]);
const reelCycle = computed(() => `${(reelSet.value.length * SECONDS_PER_CARD).toFixed(1)}s`);

const reducedMotion = () =>
    typeof window !== 'undefined' && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

const wait = (duration) => new Promise((resolve) => {
    timer = setTimeout(resolve, duration);
});

const query = () => {
    const params = {};

    if (form.genre) {
        params.genre = form.genre;
    }

    if (form.budget) {
        params.budget = form.budget;
    }

    if (form.launcher) {
        params.launcher = form.launcher;
    }

    if (form.discounted && props.can_filter_discount) {
        params.discounted = 1;
    }

    return params;
};

const failureMessage = (error) => {
    if (error.response?.status === 429) {
        return 'Trop de tirages d’affilée. Réessaie dans une minute.';
    }

    if (error.response?.status === 422) {
        return Object.values(error.response.data?.errors ?? {})[0]?.[0]
            ?? 'Les filtres choisis sont invalides.';
    }

    return 'Le tirage a échoué. Réessaie dans un instant.';
};

const spokenResult = (drawn) => {
    const percent = discountPercent(drawn.initial_price, drawn.lowest_key_price);
    const parts = [
        `Jeu tiré : ${drawn.name}`,
        `à partir de ${formatCurrency(drawn.lowest_key_price)}`,
    ];

    if (percent !== null) {
        parts.push(discountSpoken(percent).toLowerCase());
    }

    return `${parts.join(', ')}.`;
};

const announce = async (text) => {
    // Vidée d'abord : une phrase identique à la précédente est relue.
    announcement.value = '';
    await nextTick();
    announcement.value = text;
};

const roll = async () => {
    if (busy.value) {
        return;
    }

    const current = ++rolls;
    const animated = !reducedMotion();

    busy.value = true;
    notice.value = '';
    cartError.value = '';
    message.value = '';

    // Sans animation, l'ancien résultat reste affiché jusqu'au nouveau.
    if (animated) {
        // Le bouton « Relancer » disparaît avec le résultat : le focus reste dans la zone.
        const focusWasInStage = stage.value?.contains(document.activeElement);

        status.value = 'rolling';
        announce('Tirage en cours…');

        if (focusWasInStage) {
            stage.value?.focus();
        }
    }

    let response = null;
    let failure = null;

    try {
        [response] = await Promise.all([
            axios.get(route('surprise.draw'), { params: query() }),
            animated ? wait(ROLL_DURATION) : Promise.resolve(),
        ]);
    } catch (error) {
        failure = failureMessage(error);
    }

    if (current !== rolls) {
        return;
    }

    busy.value = false;

    if (failure !== null) {
        game.value = null;
        status.value = 'error';
        message.value = failure;
        announce(failure);

        return;
    }

    const { data } = response;

    if (data.game === null) {
        game.value = null;
        status.value = 'empty';
        message.value = data.message;
        announce(data.message);

        return;
    }

    game.value = data.game;
    status.value = 'result';
    notice.value = data.reset ? data.message : '';
    announce(`${spokenResult(data.game)}${data.reset ? ` ${data.message}` : ''}`);
};

const addToCart = async () => {
    if (!game.value?.offer_id) {
        return;
    }

    cartError.value = '';

    if (!await cart.addOffer({ offerId: game.value.offer_id })) {
        cartError.value = cart.error;
    }
};

onBeforeUnmount(() => {
    clearTimeout(timer);
    rolls++;
});
</script>

<template>
    <Head title="Surprends-moi" />
    <PublicNavbar />

    <main class="min-h-screen w-full bg-[#111217] py-10 text-white">
        <div class="mx-auto max-w-4xl px-4">
            <h1 class="font-gg-display text-3xl font-bold">Surprends-moi</h1>
            <p class="mt-2 max-w-2xl text-gg-soft">
                Tu ne sais pas quoi jouer ? Choisis tes filtres, lance le dé et découvre un jeu
                actuellement en vente.
            </p>

            <form
                class="mt-8 grid gap-4 rounded-xl border border-white/10 bg-[#171923] p-4 sm:grid-cols-2 sm:p-6 lg:grid-cols-[1fr_1fr_1fr_auto_auto] lg:items-end"
                aria-label="Filtres du tirage"
                @submit.prevent="roll"
            >
                <div class="flex flex-col gap-1">
                    <InputLabel for="surprise-genre" value="Genre" />
                    <SelectInput id="surprise-genre" v-model="form.genre" :options="genreOptions" />
                </div>

                <div class="flex flex-col gap-1">
                    <InputLabel for="surprise-budget" value="Budget" />
                    <SelectInput id="surprise-budget" v-model="form.budget" :options="budgetOptions" />
                </div>

                <div v-if="launchers.length > 0" class="flex flex-col gap-1">
                    <InputLabel for="surprise-launcher" value="Launcher" />
                    <SelectInput id="surprise-launcher" v-model="form.launcher" :options="launcherOptions" />
                </div>

                <label
                    v-if="can_filter_discount"
                    for="surprise-discounted"
                    class="flex min-h-11 cursor-pointer items-center gap-2 text-sm text-gg-ink"
                >
                    <Checkbox id="surprise-discounted" v-model:checked="form.discounted" />
                    En promotion uniquement
                </label>

                <button type="submit" class="gg-btn-primary" :disabled="busy">
                    Lancer le dé
                </button>
            </form>

            <!-- Zone du tirage : annoncée par la région `aria-live` plus bas. -->
            <section
                ref="stage"
                tabindex="-1"
                aria-label="Résultat du tirage"
                class="mt-8 rounded-xl focus:outline-none"
                :aria-busy="busy ? 'true' : 'false'"
            >
                <div v-if="rolling" class="surprise-window" data-testid="surprise-reel">
                    <div class="surprise-strip" :style="{ '--surprise-cycle': reelCycle }" aria-hidden="true">
                        <div
                            v-for="(card, index) in reelCards"
                            :key="`${card.id}-${index}`"
                            class="surprise-card bg-gradient-to-br from-slate-700 to-slate-950"
                        >
                            <img v-if="card.image" :src="card.image" alt="" class="h-full w-full object-cover" />
                        </div>
                    </div>
                </div>

                <article
                    v-else-if="status === 'result' && game"
                    class="overflow-hidden rounded-xl border border-white/10 bg-[#171923] shadow-xl md:grid md:grid-cols-[minmax(0,1.1fr)_minmax(0,1fr)]"
                >
                    <div class="relative aspect-[4/3] bg-gradient-to-br from-slate-700 to-slate-950 md:aspect-auto md:min-h-72">
                        <img
                            v-if="game.image"
                            :src="game.image"
                            :alt="`Couverture de ${game.name}`"
                            class="absolute inset-0 h-full w-full object-cover"
                        />
                        <span
                            v-if="discount !== null"
                            class="absolute right-3 top-3 rounded bg-orange-400 px-2 py-1 text-sm font-bold text-black"
                        >
                            <span aria-hidden="true">{{ discountBadge(discount) }}</span>
                            <span class="sr-only">{{ discountSpoken(discount) }}</span>
                        </span>
                    </div>

                    <div class="flex flex-col gap-4 p-5 sm:p-6">
                        <div>
                            <h2
                                class="font-gg-display text-2xl font-bold [overflow-wrap:anywhere]"
                            >
                                {{ game.name }}
                            </h2>
                            <p class="mt-1 text-sm text-gg-soft">
                                {{ [game.types.map((type) => type.name).join(', ') || 'Jeu vidéo', game.launcher_label].filter(Boolean).join(' · ') }}
                            </p>
                        </div>

                        <p
                            v-if="notice"
                            class="rounded-md border border-gg-wait/40 bg-gg-wait/10 px-3 py-2 text-sm text-gg-wait"
                        >
                            {{ notice }}
                        </p>

                        <div class="flex items-baseline gap-3">
                            <span class="text-3xl font-extrabold text-lime-400">
                                <span class="sr-only">À partir de </span>
                                {{ formatCurrency(game.lowest_key_price) }}
                            </span>
                            <span v-if="discount !== null" class="text-sm text-gg-soft line-through">
                                <span class="sr-only">Prix du marché : </span>
                                {{ formatCurrency(game.initial_price) }}
                            </span>
                        </div>
                        <p class="-mt-2 text-xs text-gg-faint">
                            {{ game.available_keys_count }}
                            {{ game.available_keys_count === 1 ? 'offre' : 'offres' }}
                        </p>

                        <p
                            v-if="cartError"
                            role="alert"
                            class="rounded-md border border-red-400/40 bg-red-400/10 px-3 py-2 text-sm text-red-300"
                        >
                            {{ cartError }}
                        </p>

                        <div class="mt-auto flex flex-wrap gap-3">
                            <button
                                type="button"
                                class="gg-btn-primary"
                                :disabled="!game.offer_id || cart.hasOffer(game.offer_id)"
                                @click="addToCart"
                            >
                                {{ cart.hasOffer(game.offer_id) ? 'Déjà dans le panier' : 'Ajouter au panier' }}
                            </button>
                            <Link :href="game.url" class="gg-btn-secondary">Voir la fiche</Link>
                            <button type="button" class="gg-btn-secondary" @click="roll">Relancer</button>
                        </div>
                    </div>
                </article>

                <EmptyState
                    v-else-if="status === 'empty' || status === 'error'"
                    :title="message"
                />

                <EmptyState
                    v-else
                    title="Ton prochain jeu t’attend."
                    description="Appuie sur « Lancer le dé » pour en tirer un au hasard."
                />
            </section>

            <!-- Vide au chargement : la zone n'annonce que les changements. -->
            <p class="sr-only" role="status" aria-live="polite">{{ announcement }}</p>
        </div>
    </main>

    <SiteFooter />
</template>

<style scoped>
.surprise-window {
    overflow: hidden;
    border-radius: 0.75rem;
    border: 1px solid rgb(255 255 255 / 0.1);
    background: #171923;
    padding: 1rem 0;
}

.surprise-strip {
    display: flex;
    width: max-content;
    gap: 1rem;
    animation: surprise-scroll var(--surprise-cycle, 3s) linear infinite;
}

.surprise-card {
    height: 11rem;
    width: 15rem;
    flex: none;
    overflow: hidden;
    border-radius: 0.5rem;
}

@keyframes surprise-scroll {
    from {
        transform: translateX(0);
    }

    to {
        transform: translateX(calc(-50% - 0.5rem));
    }
}

/* Sans animation : le résultat arrive tout de suite, la bande ne bouge pas. */
@media (prefers-reduced-motion: reduce) {
    .surprise-strip {
        animation: none;
    }
}
</style>
