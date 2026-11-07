<template>
    <main class="min-h-screen w-full bg-[#111217] px-0 py-10 text-white">
        <h1 class="mb-8 px-4 text-3xl font-bold">Catalogue des jeux</h1>

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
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
                    <p class="mt-2 text-xs text-slate-500">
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
                            {{ formatPrice(game.initial_price) }}
                        </span>
                        <span v-else />

                        <span
                            v-if="hasPrice(game.lowest_key_price)"
                            class="text-lg font-extrabold text-lime-400"
                        >
                            <span class="sr-only">À partir de </span>
                            {{ formatPrice(game.lowest_key_price) }}
                        </span>
                        <span v-else class="text-right text-sm text-slate-400">
                            Aucune offre
                        </span>
                    </div>
                </div>
            </article>
        </div>

        <nav
            v-if="games.links?.length > 3"
            class="mt-8 flex flex-wrap justify-center gap-2"
            aria-label="Pagination"
        >
            <template v-for="link in games.links" :key="link.label">
                <Link
                    v-if="link.url"
                    :href="link.url"
                    preserve-scroll
                    :aria-current="link.active ? 'page' : undefined"
                    class="rounded-md px-3 py-2 text-sm transition"
                    :class="link.active
                        ? 'bg-lime-400 font-semibold text-slate-950'
                        : 'bg-white/10 text-white hover:bg-white/20'"
                >
                    {{ paginationLabel(link.label) }}
                </Link>
                <span
                    v-else
                    aria-disabled="true"
                    class="cursor-not-allowed rounded-md px-3 py-2 text-sm text-slate-500"
                >
                    {{ paginationLabel(link.label) }}
                </span>
            </template>
        </nav>
    </main>
</template>

<script setup>
import { Link } from '@inertiajs/vue3';

function paginationLabel(label) {
    return label.replaceAll('&laquo;', '«').replaceAll('&raquo;', '»');
}

function formatPrice(price) {
    return new Intl.NumberFormat('fr-FR', {
        style: 'currency',
        currency: 'EUR',
    }).format(Number(price));
}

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

defineProps({
    games: {
        type: Object,
        default: () => ({ data: [] }),
    },
});
</script>