<script setup>
import FlashMessages from '@/Components/Account/FlashMessages.vue';
import PublicNavbar from '@/Components/Catalog/PublicNavbar.vue';
import PriceWithFee from '@/Components/Catalog/PriceWithFee.vue';
import SellerReputation from '@/Components/Catalog/SellerReputation.vue';
import SiteFooter from '@/Components/Catalog/SiteFooter.vue';
import { useCartStore } from '@/stores/cart';
import { discountBadge, discountPercent, discountSpoken } from '@/utils/discount';
import { formatCurrency } from '@/utils/format';
import { Head, Link } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps({
    game: {
        type: Object,
        required: true,
    },
    offers: {
        type: Array,
        default: () => [],
    },
    // Vendeurs pros ayant une offre ici : raison sociale, adresse, SIREN, contact.
    professional_sellers: {
        type: Array,
        default: () => [],
    },
    // Filtre launcher du catalogue appliqué à la fiche, ou null.
    launcher_filter: {
        type: Object,
        default: null,
    },
});

const cart = useCartStore();
// Le serveur range d'abord les offres du filtre : la première est la moins chère d'entre elles.
const lowestPrice = computed(() => props.offers[0]?.paid_price ?? null);
const bestOffer = computed(() => props.offers[0] ?? null);
const filterLabel = computed(() => props.launcher_filter?.launchers.map(({ label }) => label).join(' · ') ?? '');
const shownOffersCount = computed(() => props.launcher_filter?.matching_count ?? props.offers.length);
const discount = computed(() => discountPercent(props.game.initial_price, lowestPrice.value));
// Launchers des offres en vente, rangés par le serveur : « Steam · GOG ».
const launchersLabel = computed(() => props.game.launchers.map(({ label }) => label).join(' · '));
// « Steam », « Steam ou GOG » : le compte sur lequel activer la clé.
const launchersOr = computed(() => props.game.launchers.map(({ label }) => label).join(' ou '));
const platformLabel = computed(() => {
    if (launchersLabel.value) {
        return `PC · ${launchersLabel.value}`;
    }

    return props.game.steam_id ? 'PC · Steam' : 'Jeu vidéo';
});
const offerInCart = (offerId) => cart.hasOffer(offerId);
const addOfferToCart = (offer) => cart.addOffer({ offerId: offer.id });
</script>

<template>
    <Head :title="game.name" />
    <PublicNavbar />

    <main class="min-h-screen w-full bg-[#111217] py-8 text-white sm:py-10">
        <div class="mx-auto max-w-screen-xl px-4">
            <nav aria-label="Fil d’Ariane" class="mb-6 text-sm text-slate-400">
                <Link href="/" class="transition hover:text-white">Accueil</Link>
                <span class="mx-2" aria-hidden="true">/</span>
                <Link :href="route('games.index')" class="transition hover:text-white">Catalogue</Link>
                <span class="mx-2" aria-hidden="true">/</span>
                <span class="text-slate-300">{{ game.name }}</span>
            </nav>

            <FlashMessages class="mb-6" />

            <section class="grid gap-7 lg:grid-cols-[minmax(0,1.2fr)_minmax(20rem,0.95fr)] lg:gap-8">
                <div class="space-y-3">
                    <div class="relative aspect-[16/10] overflow-hidden rounded-2xl border border-white/5 bg-gradient-to-br from-violet-950 via-slate-900 to-black">
                        <img
                            v-if="game.image"
                            :src="game.image"
                            :alt="`Visuel de ${game.name}`"
                            class="absolute inset-0 h-full w-full object-cover"
                        />
                        <div class="absolute inset-0 bg-gradient-to-t from-black/60 via-transparent to-black/10" />
                        <span class="absolute bottom-4 left-4 rounded-full border border-white/10 bg-black/50 px-3 py-1 text-xs font-semibold text-slate-200 backdrop-blur">
                            {{ platformLabel }}
                        </span>
                    </div>
                    <div role="group" class="grid grid-cols-4 gap-3" aria-label="Galerie du jeu">
                        <div class="aspect-[4/2.5] overflow-hidden rounded-lg border border-lime-400/70 bg-gradient-to-br from-violet-950 to-slate-900">
                            <img
                                v-if="game.image"
                                :src="game.image"
                                :alt="`Miniature de ${game.name}`"
                                class="h-full w-full object-cover opacity-80"
                            />
                        </div>
                        <div
                            v-for="item in 3"
                            :key="item"
                            class="aspect-[4/2.5] rounded-lg border border-white/5 bg-gradient-to-br from-[#27203d] to-[#171923]"
                            aria-hidden="true"
                        />
                    </div>
                </div>

                <div class="flex flex-col">
                    <h1 class="text-3xl font-extrabold tracking-tight sm:text-4xl">
                        {{ game.name }}
                    </h1>

                    <div class="mt-3 flex flex-wrap gap-2">
                        <span
                            v-for="type in game.types"
                            :key="type.name"
                            class="rounded-full bg-[#20232c] px-3 py-1 text-xs font-medium text-slate-300"
                        >
                            {{ type.name }}
                        </span>
                        <span
                            v-if="game.types.length === 0"
                            class="rounded-full bg-[#20232c] px-3 py-1 text-xs font-medium text-slate-300"
                        >
                            Jeu vidéo
                        </span>
                    </div>

                    <div class="mt-5 flex items-center gap-3 rounded-xl border border-white/5 bg-[#171923] p-4">
                        <span class="grid h-9 w-9 shrink-0 place-items-center rounded-lg bg-[#242732] text-slate-300" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="h-5 w-5">
                                <rect x="3" y="5" width="18" height="14" rx="2" />
                                <path d="M7 9h4M9 7v4m5 1h.01M17 10h.01" />
                            </svg>
                        </span>
                        <div class="min-w-0 flex-1">
                            <p class="text-sm font-semibold text-slate-200">
                                Clé {{ platformLabel }}
                                <template v-if="launchersLabel">
                                    — à activer sur ton compte {{ launchersOr }}
                                </template>
                            </p>
                            <p v-if="launchersLabel" class="mt-1 flex flex-wrap gap-x-4 text-sm" data-test="activation-links">
                                <Link
                                    v-for="launcher in game.launchers"
                                    :key="launcher.value"
                                    :href="route('activation.show', { launcher: launcher.value })"
                                    class="inline-flex min-h-11 items-center font-semibold text-lime-400 underline decoration-lime-400/40 underline-offset-4 hover:text-lime-300 focus-visible:outline focus-visible:outline-2 focus-visible:outline-lime-400"
                                >
                                    Comment activer ?
                                    <span :class="game.launchers.length > 1 ? 'ml-1' : 'sr-only'">
                                        <template v-if="game.launchers.length > 1">({{ launcher.label }})</template>
                                        <template v-else>sur {{ launcher.label }}</template>
                                    </span>
                                </Link>
                            </p>
                            <p class="mt-0.5 text-xs text-slate-400">
                                {{ launchersLabel ? 'Le launcher de chaque offre est indiqué à côté du vendeur.' : '' }}
                                Le code de la clé n’est pas affiché avant l’achat.
                            </p>
                        </div>
                        <a
                            v-if="game.steam_url"
                            :href="game.steam_url"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="shrink-0 text-xs font-semibold text-lime-400 underline decoration-lime-400/40 underline-offset-4 hover:text-lime-300"
                        >
                            Fiche Steam
                        </a>
                    </div>

                    <div class="mt-3 rounded-2xl border border-white/5 bg-[#171923] p-5 sm:p-6">
                        <p class="text-sm text-slate-400">Meilleure offre</p>

                        <div v-if="lowestPrice !== null" class="mt-1 flex flex-wrap items-center gap-3">
                            <p class="font-gg-mono text-3xl font-extrabold text-lime-400 sm:text-4xl">
                                {{ formatCurrency(lowestPrice) }}
                            </p>
                            <span
                                v-if="discount !== null"
                                class="rounded-md bg-orange-400 px-2 py-1 text-sm font-bold text-black"
                            >
                                <span aria-hidden="true">{{ discountBadge(discount) }}</span>
                                <span class="sr-only">{{ discountSpoken(discount) }}</span>
                            </span>
                        </div>
                        <p v-else class="mt-2 text-lg font-semibold text-slate-300">Aucune offre disponible</p>

                        <div v-if="bestOffer" class="mt-3" data-test="best-offer-final-price">
                            <p v-if="bestOffer.service_fee > 0" class="text-base">
                                <PriceWithFee
                                    :price="bestOffer.paid_price"
                                    :fee="bestOffer.service_fee"
                                    :final-price="bestOffer.final_price"
                                />
                            </p>
                            <p class="mt-1 text-xs text-slate-300">
                                Total final affiché avant paiement, sans surprise.
                            </p>
                        </div>

                        <p v-if="game.initial_price !== null && lowestPrice !== null" class="mt-2 text-sm text-slate-400">
                            Prix de référence : {{ formatCurrency(game.initial_price) }}
                        </p>
                        <p class="mt-3 text-xs leading-relaxed text-slate-400">
                            {{ shownOffersCount }} {{ shownOffersCount === 1 ? 'clé disponible' : 'clés disponibles' }}
                            <template v-if="launcher_filter">sur {{ filterLabel }}</template>
                            <template v-else>auprès des vendeurs</template>.
                            Le prix de l’offre est le prix de la clé, promotion comprise.
                        </p>

                        <a
                            href="#offres"
                            class="mt-5 flex min-h-12 w-full items-center justify-center rounded-lg bg-lime-400 px-5 py-3 text-center font-bold text-[#151710] transition hover:bg-lime-300 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-lime-300"
                        >
                            Comparer les offres
                        </a>

                        <ul class="mt-4 space-y-2 text-xs text-slate-400">
                            <li class="flex items-start gap-2">
                                <span class="text-lime-400" aria-hidden="true">✓</span>
                                Compare les prix et les vendeurs avant de choisir.
                            </li>
                            <li class="flex items-start gap-2">
                                <span class="text-lime-400" aria-hidden="true">✓</span>
                                Les codes des clés restent privés sur cette page.
                            </li>
                        </ul>
                    </div>
                </div>
            </section>

            <section class="mt-12 grid gap-6 md:grid-cols-[minmax(0,1fr)_minmax(16rem,0.7fr)]">
                <div class="rounded-2xl border border-white/5 bg-[#171923] p-5 sm:p-6">
                    <h2 class="text-xl font-bold">Informations du catalogue</h2>
                    <p class="mt-2 text-sm leading-relaxed text-slate-400">
                        Les informations ci-dessous proviennent des données disponibles pour cette fiche.
                    </p>
                </div>
                <dl class="grid grid-cols-2 gap-3">
                    <div class="rounded-xl border border-white/5 bg-[#171923] p-4">
                        <dt class="text-xs text-slate-400">Launchers d’activation</dt>
                        <dd class="mt-2 font-semibold">{{ launchersLabel || 'Aucune offre' }}</dd>
                    </div>
                    <div class="rounded-xl border border-white/5 bg-[#171923] p-4">
                        <dt class="text-xs text-slate-400">Offres en stock</dt>
                        <dd class="mt-2 font-gg-mono font-bold text-lime-400">{{ offers.length }}</dd>
                    </div>
                    <div class="col-span-2 rounded-xl border border-white/5 bg-[#171923] p-4">
                        <dt class="text-xs text-slate-400">Genres</dt>
                        <dd class="mt-2 font-medium">
                            {{ game.types.map((type) => type.name).join(', ') || 'Non renseignés' }}
                        </dd>
                    </div>
                </dl>
            </section>

            <section id="offres" class="mt-12 scroll-mt-6">
                <div class="mb-4">
                    <h2 class="text-2xl font-extrabold">Offres des vendeurs</h2>
                    <p class="mt-1 text-sm text-slate-400">
                        {{ offers.length }} {{ offers.length === 1 ? 'clé disponible' : 'clés disponibles' }}
                    </p>
                    <p class="mt-2 text-sm text-slate-300">
                        <Link
                            :href="route('warranty')"
                            class="inline-flex min-h-11 items-center font-semibold text-lime-400 underline decoration-lime-400/40 underline-offset-4 hover:text-lime-300"
                        >
                            Garantie ggdeals incluse
                        </Link>
                        <span class="text-slate-400">: une clé qui ne marche pas, tu la signales.</span>
                    </p>
                    <p v-if="launcher_filter" class="mt-2 text-sm text-slate-300" data-test="launcher-filter-note">
                        Offres {{ filterLabel }} en premier
                        <span aria-hidden="true">·</span>
                        <Link
                            :href="launcher_filter.clear_url"
                            class="font-semibold text-lime-400 underline decoration-lime-400/40 underline-offset-4 hover:text-lime-300"
                        >
                            voir toutes les offres
                        </Link>
                    </p>
                </div>

                <div v-if="offers.length > 0" class="overflow-hidden rounded-xl border border-white/5 bg-[#171923]">
                    <ul class="space-y-3 p-3 sm:hidden">
                        <li
                            v-for="offer in offers"
                            :key="offer.id"
                            class="rounded-lg border border-white/5 bg-[#1d202a] p-4"
                        >
                            <div class="flex items-start justify-between gap-3">
                                <div class="min-w-0">
                                    <p class="break-words font-semibold text-slate-100">{{ offer.seller }}</p>
                                    <p class="mt-1 text-xs text-slate-400" data-test="seller-type">{{ offer.seller_type }}</p>
                                    <p v-if="offer.seller_ref" class="mt-1 text-xs">
                                        <a
                                            :href="`#vendeur-${offer.seller_ref}`"
                                            class="inline-flex min-h-11 items-center font-semibold text-lime-400 underline decoration-lime-400/40 underline-offset-4 hover:text-lime-300 focus-visible:outline focus-visible:outline-2 focus-visible:outline-lime-400"
                                        >
                                            Qui vend ?
                                            <span class="sr-only">{{ offer.seller }}</span>
                                        </a>
                                    </p>
                                    <p v-if="offer.seller_reputation" class="mt-1 text-xs text-slate-300">
                                        <SellerReputation :reputation="offer.seller_reputation" />
                                    </p>
                                    <p class="mt-2">
                                        <span class="sr-only">Launcher : </span>
                                        <span class="inline-flex rounded-full border border-white/10 bg-black/20 px-2.5 py-0.5 text-xs font-semibold text-slate-200">
                                            {{ offer.launcher_label }}
                                        </span>
                                    </p>
                                </div>
                                <p class="shrink-0 text-right text-sm">
                                    <PriceWithFee
                                        :price="offer.paid_price"
                                        :fee="offer.service_fee"
                                        :final-price="offer.final_price"
                                        class="max-w-[10.5rem]"
                                    />
                                </p>
                            </div>
                            <div class="mt-3 flex items-center justify-between gap-3 border-t border-white/5 pt-3 text-xs">
                                <span class="text-slate-300">
                                    {{ offer.promotion > 0 ? 'Clé en promotion' : 'Clé standard' }}
                                </span>
                                <span v-if="offer.promotion > 0" class="font-gg-mono font-semibold text-orange-300">
                                    -{{ offer.promotion }} %
                                </span>
                            </div>
                            <button
                                type="button"
                                class="mt-3 w-full rounded-lg border border-lime-400/40 px-4 py-2 text-sm font-semibold text-lime-300 hover:bg-lime-400/10 disabled:cursor-default disabled:border-white/10 disabled:text-slate-400"
                                :disabled="offerInCart(offer.id) || !offer.available || cart.loading"
                                @click="addOfferToCart(offer)"
                            >
                                {{ offerInCart(offer.id) ? 'Déjà dans le panier' : 'Ajouter au panier' }}
                            </button>
                        </li>
                    </ul>

                    <div class="hidden overflow-x-auto sm:block">
                        <table class="w-full min-w-[50rem] text-left text-sm">
                            <thead class="bg-[#1d202a] text-xs font-semibold text-slate-400">
                                <tr>
                                    <th scope="col" class="px-5 py-4">Vendeur</th>
                                    <th scope="col" class="px-5 py-4">Launcher</th>
                                    <th scope="col" class="px-5 py-4">Type d’offre</th>
                                    <th scope="col" class="px-5 py-4">Promotion</th>
                                    <th scope="col" class="px-5 py-4">Prix final</th>
                                    <th scope="col" class="px-5 py-4"><span class="sr-only">Action</span></th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-white/5">
                                <tr v-for="offer in offers" :key="offer.id" class="transition hover:bg-white/[0.025]">
                                    <th scope="row" class="px-5 py-4 font-semibold text-slate-100">
                                        {{ offer.seller }}
                                        <span class="mt-1 block text-xs font-normal text-slate-400" data-test="seller-type">{{ offer.seller_type }}</span>
                                        <span v-if="offer.seller_ref" class="block text-xs font-normal">
                                            <a
                                                :href="`#vendeur-${offer.seller_ref}`"
                                                class="inline-flex min-h-11 items-center font-semibold text-lime-400 underline decoration-lime-400/40 underline-offset-4 hover:text-lime-300 focus-visible:outline focus-visible:outline-2 focus-visible:outline-lime-400"
                                            >
                                                Qui vend ?
                                                <span class="sr-only">{{ offer.seller }}</span>
                                            </a>
                                        </span>
                                        <span v-if="offer.seller_reputation" class="mt-1 block text-xs font-normal text-slate-300">
                                            <SellerReputation :reputation="offer.seller_reputation" />
                                        </span>
                                    </th>
                                    <td class="whitespace-nowrap px-5 py-4">
                                        <span class="inline-flex rounded-full border border-white/10 bg-black/20 px-2.5 py-0.5 text-xs font-semibold text-slate-200">
                                            {{ offer.launcher_label }}
                                        </span>
                                    </td>
                                    <td class="px-5 py-4 text-slate-300">
                                        {{ offer.promotion > 0 ? 'Clé en promotion' : 'Clé standard' }}
                                    </td>
                                    <td class="px-5 py-4 font-gg-mono font-semibold text-orange-300">
                                        {{ offer.promotion > 0 ? `-${offer.promotion} %` : '—' }}
                                    </td>
                                    <td class="whitespace-nowrap px-5 py-4">
                                        <PriceWithFee
                                            :price="offer.paid_price"
                                            :fee="offer.service_fee"
                                            :final-price="offer.final_price"
                                        />
                                    </td>
                                    <td class="whitespace-nowrap px-5 py-4 text-right">
                                        <button
                                            type="button"
                                            class="rounded-lg border border-lime-400/40 px-4 py-2 text-sm font-semibold text-lime-300 hover:bg-lime-400/10 disabled:cursor-default disabled:border-white/10 disabled:text-slate-400"
                                            :disabled="offerInCart(offer.id) || cart.loading"
                                            @click="addOfferToCart(offer)"
                                        >
                                            {{ offerInCart(offer.id) ? 'Dans le panier' : 'Ajouter' }}
                                        </button>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
                <div v-else class="rounded-xl border border-white/5 bg-[#171923] px-5 py-10 text-center">
                    <p class="font-semibold text-slate-200">Aucune clé en vente pour le moment.</p>
                    <p class="mt-2 text-sm text-slate-400">Reviens plus tard pour consulter les nouvelles offres.</p>
                </div>
            </section>

            <section
                v-if="professional_sellers.length > 0"
                class="mt-12"
                aria-labelledby="qui-vend"
                data-test="who-sells"
            >
                <h2 id="qui-vend" class="text-2xl font-extrabold">Qui vend ?</h2>
                <p class="mt-1 text-sm text-slate-400">
                    Les coordonnées des vendeurs professionnels qui proposent ce jeu.
                </p>

                <div class="mt-4 grid gap-4 md:grid-cols-2">
                    <article
                        v-for="seller in professional_sellers"
                        :id="`vendeur-${seller.ref}`"
                        :key="seller.ref"
                        class="scroll-mt-6 rounded-xl border border-white/5 bg-[#171923] p-5"
                    >
                        <h3 class="break-words text-lg font-bold text-slate-100">{{ seller.company_name }}</h3>
                        <p class="mt-1 text-xs font-semibold text-lime-400">Vendeur pro</p>

                        <dl class="mt-4 space-y-3 text-sm">
                            <div>
                                <dt class="text-xs text-slate-400">Adresse</dt>
                                <dd class="break-words text-slate-200">{{ seller.address }}</dd>
                            </div>
                            <div>
                                <dt class="text-xs text-slate-400">SIREN</dt>
                                <dd class="font-gg-mono text-slate-200">{{ seller.siren }}</dd>
                            </div>
                            <div>
                                <dt class="text-xs text-slate-400">Contact</dt>
                                <dd class="break-all">
                                    <a
                                        :href="`mailto:${seller.contact_email}`"
                                        class="text-lime-400 underline decoration-lime-400/40 underline-offset-4 hover:text-lime-300"
                                    >
                                        {{ seller.contact_email }}
                                    </a>
                                </dd>
                            </div>
                            <div>
                                <dt class="text-xs text-slate-400">Engagement</dt>
                                <dd class="text-slate-200">{{ seller.commitment }}</dd>
                            </div>
                        </dl>
                    </article>
                </div>
            </section>

            <div class="mt-10">
                <Link :href="route('games.index')" class="text-sm font-semibold text-lime-400 underline decoration-lime-400/40 underline-offset-4 hover:text-lime-300">
                    Retour au catalogue
                </Link>
            </div>
        </div>
    </main>

    <SiteFooter />
</template>
