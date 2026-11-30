<script setup>
import CartDrawer from '@/Components/Catalog/CartDrawer.vue';
import { useCartStore } from '@/stores/cart';
import { Link, router, usePage } from '@inertiajs/vue3';
import { computed, nextTick, onMounted, ref } from 'vue';

const cart = useCartStore();
const page = usePage();
const user = computed(() => page.props.auth?.user);
const search = ref('');
const menuOpen = ref(false);
const menuButton = ref(null);

// Chemin et requête de la page courante : « Promotions » est le catalogue filtré.
const location = computed(() => new URL(page.url, 'http://localhost'));
const isGamesPage = computed(() => location.value.pathname.startsWith('/games'));
const isPromotions = computed(() => isGamesPage.value && location.value.searchParams.get('discounted') === '1');
const isCatalogue = computed(() => isGamesPage.value && !isPromotions.value);
const isSurprisePage = computed(() => location.value.pathname.startsWith('/surprise'));

// Vendeur : ses clés. Acheteur : la demande de vendeur. Invité : l'inscription.
const sellHref = computed(() => {
    if (!user.value) {
        return route('register');
    }

    return user.value.role === 'seller' ? route('seller.keys.index') : route('profile.seller-request.create');
});

const linkClass =
    'flex min-h-11 items-center whitespace-nowrap rounded-md px-3 text-sm transition hover:text-lime-300 focus-visible:outline focus-visible:outline-2 focus-visible:outline-lime-400';
const activeClass = (active) => (active ? 'font-semibold text-lime-400' : 'text-slate-300');
const whiteButton =
    'min-h-11 items-center rounded-lg bg-slate-100 px-4 text-sm font-semibold text-[#111217] transition hover:bg-white focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-lime-400';

const submitSearch = () => {
    const term = search.value.trim();

    menuOpen.value = false;
    router.get(route('games.index'), term === '' ? {} : { search: term });
};

const closeMenu = () => {
    menuOpen.value = false;
    nextTick(() => menuButton.value?.focus());
};

onMounted(() => {
    cart.load();
    // Recherche déjà en cours sur le catalogue : le champ la reprend.
    search.value = isGamesPage.value ? (location.value.searchParams.get('search') ?? '') : '';
});
</script>

<template>
    <header
        class="sticky top-0 z-40 border-b border-white/10 bg-[#111217]/95 text-white backdrop-blur"
        @keydown.esc="menuOpen && closeMenu()"
    >
        <div class="mx-auto flex min-h-16 max-w-screen-2xl flex-wrap items-center gap-x-3 gap-y-2 px-4 py-2 xl:flex-nowrap xl:gap-x-5">
            <Link
                :href="route('home')"
                class="flex min-h-11 shrink-0 items-center gap-2 rounded-md focus-visible:outline focus-visible:outline-2 focus-visible:outline-lime-400"
            >
                <span class="grid h-8 w-8 place-items-center rounded-md bg-lime-400 font-gg-display text-sm font-bold text-[#111217]" aria-hidden="true">gg</span>
                <span class="font-gg-display text-lg font-bold">ggdeals</span>
            </Link>

            <!-- Grand écran (1280 px et plus) : liens et recherche sur la ligne. En dessous : menu replié. -->
            <nav
                id="menu-principal"
                aria-label="Navigation principale"
                class="order-last w-full flex-col gap-1 xl:order-none xl:flex xl:w-auto xl:flex-row xl:items-center xl:gap-1"
                :class="menuOpen ? 'flex' : 'hidden'"
            >
                <Link :href="route('games.index')" :aria-current="isCatalogue ? 'page' : undefined" :class="[linkClass, activeClass(isCatalogue)]">
                    Catalogue
                </Link>
                <Link :href="route('games.index', { discounted: 1 })" :aria-current="isPromotions ? 'page' : undefined" :class="[linkClass, activeClass(isPromotions)]">
                    Promotions
                </Link>
                <Link :href="sellHref" :class="[linkClass, 'text-slate-300']">
                    Vendre mes clés
                </Link>
                <Link :href="route('surprise.index')" :aria-current="isSurprisePage ? 'page' : undefined" :class="[linkClass, activeClass(isSurprisePage), 'sm:hidden']">
                    Surprends-moi
                </Link>
                <Link v-if="user" :href="route('dashboard')" :class="[linkClass, 'text-slate-300 sm:hidden']">
                    Mon compte
                </Link>
                <Link v-else :href="route('login')" :class="[linkClass, 'text-slate-300 sm:hidden']">
                    Connexion
                </Link>
            </nav>

            <form
                role="search"
                class="order-last min-w-0 flex-1 basis-full gap-2 xl:order-none xl:flex xl:basis-auto"
                :class="menuOpen ? 'flex' : 'hidden'"
                @submit.prevent="submitSearch"
            >
                <label for="recherche-navbar" class="sr-only">Rechercher un jeu</label>
                <input
                    id="recherche-navbar"
                    v-model="search"
                    type="search"
                    name="search"
                    maxlength="255"
                    placeholder="Rechercher un jeu…"
                    autocomplete="off"
                    class="min-h-11 min-w-0 flex-1 rounded-lg border border-gg-field bg-gg-surface px-3 text-sm text-white placeholder:text-slate-400 focus-visible:outline focus-visible:outline-2 focus-visible:outline-lime-400"
                />
                <button
                    type="submit"
                    class="min-h-11 rounded-lg bg-lime-400 px-4 text-sm font-semibold text-[#111217] transition hover:bg-lime-300 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-lime-400"
                >
                    Rechercher
                </button>
            </form>

            <div class="ml-auto flex items-center gap-2">
                <Link
                    :href="route('surprise.index')"
                    :aria-current="isSurprisePage ? 'page' : undefined"
                    class="hidden min-h-11 items-center rounded-lg border px-3 text-sm font-semibold transition hover:bg-white/5 focus-visible:outline focus-visible:outline-2 focus-visible:outline-lime-400 sm:flex"
                    :class="isSurprisePage ? 'border-lime-400 text-lime-400' : 'border-white/20 text-slate-100'"
                >
                    Surprends-moi
                </Link>
                <button
                    type="button"
                    class="relative flex min-h-11 items-center gap-2 rounded-lg border border-white/10 px-3 text-sm font-semibold text-slate-100 transition hover:border-lime-400/50 hover:bg-white/5 focus-visible:outline focus-visible:outline-2 focus-visible:outline-lime-400"
                    aria-controls="panier"
                    :aria-expanded="cart.isOpen ? 'true' : 'false'"
                    @click="cart.isOpen = true"
                >
                    <span>Panier</span>
                    <span class="grid h-5 min-w-5 place-items-center rounded-full bg-lime-400 px-1 text-xs font-bold text-[#111217]" aria-label="Nombre d’articles">
                        {{ cart.count }}
                    </span>
                </button>
                <Link v-if="user" :href="route('dashboard')" :class="[whiteButton, 'hidden sm:flex']">Mon compte</Link>
                <Link v-else :href="route('login')" :class="[whiteButton, 'hidden sm:flex']">Connexion</Link>
                <button
                    ref="menuButton"
                    type="button"
                    class="flex min-h-11 min-w-11 items-center justify-center rounded-lg border border-white/10 text-slate-100 transition hover:bg-white/5 focus-visible:outline focus-visible:outline-2 focus-visible:outline-lime-400 xl:hidden"
                    aria-controls="menu-principal"
                    :aria-expanded="menuOpen ? 'true' : 'false'"
                    :aria-label="menuOpen ? 'Fermer le menu' : 'Ouvrir le menu'"
                    @click="menuOpen = !menuOpen"
                >
                    <svg class="h-5 w-5" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true">
                        <path v-if="!menuOpen" d="M3 5h14M3 10h14M3 15h14" />
                        <path v-else d="M5 5l10 10M15 5L5 15" />
                    </svg>
                </button>
            </div>
        </div>
    </header>

    <CartDrawer :open="cart.isOpen" @close="cart.isOpen = false" />
</template>
