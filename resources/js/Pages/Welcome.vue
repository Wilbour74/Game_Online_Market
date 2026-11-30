<script setup>
import FlashMessages from '@/Components/Account/FlashMessages.vue';
import GameCard from '@/Components/Catalog/GameCard.vue';
import PublicNavbar from '@/Components/Catalog/PublicNavbar.vue';
import SiteFooter from '@/Components/Catalog/SiteFooter.vue';
import { discountBadge, discountPercent, discountSpoken } from '@/utils/discount';
import { formatCurrency } from '@/utils/format';
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps({
    featured: { type: Object, default: null },
    deals: { type: Array, default: () => [] },
    genres: { type: Array, default: () => [] },
    dice: { type: Array, default: () => [] },
    service_fee_enabled: { type: Boolean, default: false },
    // La recherche IA n'est pas encore en ligne : son bloc reste masqué.
    ai_search_enabled: { type: Boolean, default: false },
});

const page = usePage();
const user = computed(() => page.props.auth?.user ?? null);

const sellHref = computed(() => {
    if (!user.value) {
        return route('register');
    }

    return user.value.role === 'seller' ? route('seller.keys.index') : route('profile.seller-request.create');
});

const reassurances = [
    { text: 'Garantie incluse, sans supplément', href: 'warranty' },
    { text: 'Vendeurs à l’identité vérifiée' },
    { text: 'Prix final affiché, aucune option cachée' },
];

const featuredDiscount = computed(() =>
    props.featured ? discountPercent(props.featured.initial_price, props.featured.lowest_key_price) : null,
);

const featuredMeta = computed(() => {
    if (!props.featured) {
        return '';
    }

    const types = props.featured.types.map((type) => type.name).join(', ');
    const launchers = (props.featured.launchers ?? []).map(({ label }) => label).join(' · ');

    return [types, launchers].filter(Boolean).join(' · ');
});

const gradients = [
    'from-violet-900 to-slate-950',
    'from-amber-900 to-slate-950',
    'from-emerald-900 to-slate-950',
    'from-sky-900 to-slate-950',
    'from-rose-900 to-slate-950',
];
</script>

<template>
    <Head title="Clés de jeux garanties" />
    <PublicNavbar />

    <main class="min-h-screen w-full bg-[#111217] pb-16 text-white">
        <div class="mx-auto max-w-screen-2xl px-4">
            <FlashMessages class="pt-6" />

            <!-- En-tête de page -->
            <section aria-labelledby="titre-accueil" class="grid items-center gap-10 py-10 lg:grid-cols-2 lg:py-16">
                <div>
                    <p class="inline-flex items-center gap-2 rounded-full border border-white/10 bg-gg-surface px-3 py-1.5 text-xs text-gg-soft">
                        <svg class="h-3.5 w-3.5 text-gg-lime" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                            <path d="M11 2 4 11h5l-1 7 7-9h-5l1-7Z" />
                        </svg>
                        Garantie incluse sur chaque clé · Steam, Epic, GOG
                    </p>

                    <h1 id="titre-accueil" class="mt-5 font-gg-display text-5xl font-bold leading-[1.02] tracking-tight sm:text-5xl">
                        Trouve ton prochain jeu.
                        <span class="block text-gg-lime">Moins cher, et garanti.</span>
                    </h1>

                    <p class="mt-6 max-w-xl text-base leading-relaxed text-gg-soft">
                        Des vendeurs vérifiés, le prix final affiché d’avance, et une clé remplacée ou remboursée si elle ne marche pas.
                    </p>

                    <div class="mt-7 flex flex-wrap gap-3">
                        <Link :href="route('games.index')" class="gg-btn-primary">Parcourir le catalogue</Link>
                        <Link :href="route('surprise.index')" class="gg-btn-secondary">Surprends-moi</Link>
                    </div>

                    <ul class="mt-6 flex flex-col gap-2 text-sm text-gg-soft sm:flex-row sm:flex-wrap sm:gap-x-6">
                        <li v-for="item in reassurances" :key="item.text" class="flex items-center gap-2">
                            <svg class="h-4 w-4 shrink-0 text-gg-lime" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="m4 10 4 4 8-8" />
                            </svg>
                            <Link v-if="item.href" :href="route(item.href)" class="gg-focus rounded underline underline-offset-2 hover:text-gg-ink">
                                {{ item.text }}
                            </Link>
                            <span v-else>{{ item.text }}</span>
                        </li>
                    </ul>
                </div>

                <!-- À la une : le jeu en vente le plus réduit. -->
                <Link
                    v-if="featured"
                    :href="route('games.show', featured.id)"
                    class="gg-focus group block overflow-hidden rounded-2xl border border-white/10 bg-gg-surface shadow-2xl"
                    data-test="featured"
                >
                    <div class="relative flex aspect-[16/9] items-end bg-gradient-to-br from-violet-900 to-slate-950">
                        <img
                            v-if="featured.image"
                            :src="featured.image"
                            :alt="`Couverture de ${featured.name}`"
                            class="absolute inset-0 h-full w-full object-cover"
                        />
                        <div class="absolute inset-0 bg-gradient-to-t from-black/85 via-black/20 to-transparent" />
                        <span class="absolute left-4 top-4 rounded bg-black/50 px-2 py-1 font-gg-mono text-xs uppercase tracking-wider text-gg-soft">
                            À la une
                        </span>
                        <span
                            v-if="featuredDiscount !== null"
                            class="absolute right-4 top-4 rounded bg-gg-promo px-2.5 py-1 font-gg-mono text-sm font-bold text-black"
                        >
                            <span aria-hidden="true">{{ discountBadge(featuredDiscount) }}</span>
                            <span class="sr-only">{{ discountSpoken(featuredDiscount) }}</span>
                        </span>
                        <h2 class="relative z-10 px-5 pb-5 font-gg-display text-3xl font-bold leading-tight [overflow-wrap:anywhere] sm:text-4xl">
                            {{ featured.name }}
                        </h2>
                    </div>
                    <div class="flex items-end justify-between gap-4 p-5">
                        <div class="min-w-0 text-sm text-gg-soft">
                            <p class="truncate">{{ featuredMeta }}</p>
                            <p class="mt-1">
                                <span class="sr-only">Prix du marché : </span>
                                <span class="text-gg-faint line-through">{{ formatCurrency(featured.initial_price) }}</span>
                                <span v-if="service_fee_enabled" class="ml-2 text-xs text-gg-faint">+ frais de service</span>
                            </p>
                        </div>
                        <p class="shrink-0 font-gg-mono text-3xl font-bold text-gg-lime">
                            <span class="sr-only">À partir de </span>{{ formatCurrency(featured.lowest_key_price) }}
                        </p>
                    </div>
                </Link>
            </section>

            <!-- Genres -->
            <nav v-if="genres.length > 0" aria-label="Parcourir par genre">
                <ul class="flex flex-wrap gap-2">
                    <li v-for="genre in genres" :key="genre.slug">
                        <Link
                            :href="route('games.index', { genres: [genre.slug] })"
                            class="gg-focus inline-flex min-h-11 items-center rounded-full border border-white/10 bg-gg-surface px-5 text-sm text-gg-ink transition hover:border-gg-lime/60 hover:text-gg-lime"
                        >
                            {{ genre.name }}
                        </Link>
                    </li>
                </ul>
            </nav>

            <!-- Recherche IA (masquée) et dé -->
            <section v-if="dice.length > 0 || ai_search_enabled" class="mt-10 grid gap-6 lg:grid-cols-2" aria-label="Trouver un jeu">
                <!-- Emplacement du bloc « Recherche IA » : à remplir quand la recherche IA sera fusionnée. -->

                <div
                    v-if="dice.length > 0"
                    class="rounded-2xl border border-white/10 bg-gg-surface p-6"
                    :class="{ 'lg:col-span-2': !ai_search_enabled }"
                >
                    <p class="font-gg-mono text-xs uppercase tracking-wider text-gg-faint">Jeu aléatoire</p>
                    <h2 class="mt-3 font-gg-display text-2xl font-bold sm:text-3xl">Pas d’idée ? Lance le dé.</h2>
                    <p class="mt-3 max-w-2xl text-sm text-gg-soft">
                        On tire un jeu au hasard parmi ceux qui sont en vente, filtré par genre ou par budget si tu veux. Il te plaît : panier. Sinon : relance.
                    </p>
                    <ul class="mt-5 grid max-w-md grid-cols-5 gap-2 sm:gap-3" aria-label="Quelques jeux en vente">
                        <li
                            v-for="(game, index) in dice"
                            :key="game.id"
                            class="relative aspect-[3/4] overflow-hidden rounded-lg border border-white/10 bg-gradient-to-br "
                            :class="gradients[index % gradients.length]"
                        >
                            <img v-if="game.image" :src="game.image" alt="" loading="lazy" class="absolute inset-0 h-full w-full object-cover" />
                        </li>
                    </ul>
                    <Link :href="route('surprise.index')" class="gg-btn-primary mt-6">Surprends-moi</Link>
                </div>
            </section>

            <!-- Meilleures offres -->
            <section v-if="deals.length > 0" aria-labelledby="meilleures-offres" class="mt-14">
                <div class="flex flex-wrap items-end justify-between gap-3">
                    <div>
                        <h2 id="meilleures-offres" class="font-gg-display text-3xl font-bold">Meilleures offres du moment</h2>
                        <p class="mt-1 text-sm text-gg-soft">Comparées au prix officiel des boutiques.</p>
                    </div>
                    <Link :href="route('games.index', { discounted: 1, sort: 'discount_desc' })" class="gg-link text-gg-lime">
                        Tout voir
                    </Link>
                </div>
                <div class="mt-6 grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
                    <GameCard v-for="game in deals" :key="game.id" :game="game" :service-fee="service_fee_enabled" />
                </div>
            </section>

            <!-- Vendeurs -->
            <section aria-labelledby="vendre" class="mt-14 flex flex-wrap items-center justify-between gap-4 rounded-2xl border border-lime-400/30 bg-lime-400/10 p-6">
                <div class="max-w-2xl">
                    <h2 id="vendre" class="font-gg-display text-2xl font-bold">Vends tes clés</h2>
                    <p class="mt-2 text-sm text-gg-soft">
                        Fixe tes prix et tes promotions, suis tes ventes et tes revenus. Ton identité est vérifiée une fois, puis tu mets tes clés en vente.
                    </p>
                </div>
                <Link :href="sellHref" class="gg-btn-primary">Devenir vendeur</Link>
            </section>
        </div>
    </main>

    <SiteFooter />
</template>
