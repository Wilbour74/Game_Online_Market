<script setup>
import { discountBadge, discountPercent, discountSpoken } from '@/utils/discount';
import { formatCurrency } from '@/utils/format';
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps({
    game: {
        type: Object,
        required: true,
    },
    // Launchers du filtre actif du catalogue, transmis à la fiche pour qu'elle
    // montre les mêmes offres et le même prix « à partir de ».
    launchers: {
        type: Array,
        default: () => [],
    },
    // Des frais de service s'ajoutent-ils au prix de l'offre ?
    serviceFee: {
        type: Boolean,
        default: false,
    },
});

const showHref = computed(() => route('games.show', props.launchers.length > 0
    ? { game: props.game.id, launchers: props.launchers }
    : props.game.id));

const hasPrice = (price) => price !== null && price !== undefined;

const discount = computed(() => discountPercent(props.game.initial_price, props.game.lowest_key_price));

// Launchers des offres en vente (ceux du filtre s'il est actif), déjà rangés par le serveur.
const launchersLabel = computed(() => (props.game.launchers ?? []).map(({ label }) => label).join(' · '));
</script>

<template>
    <Link
        :href="showHref"
        :aria-label="`Voir les détails de ${game.name}`"
        class="block overflow-hidden rounded-xl border border-white/5 bg-[#171923] shadow-lg transition hover:-translate-y-1 hover:shadow-2xl focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-lime-400"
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
                v-if="discount !== null"
                class="absolute right-2 top-2 rounded bg-orange-400 px-2 py-1 text-xs font-bold text-black"
            >
                <span aria-hidden="true">{{ discountBadge(discount) }}</span>
                <span class="sr-only">{{ discountSpoken(discount) }}</span>
            </span>
            <h2 class="relative z-10 line-clamp-2 px-3 pb-3 [overflow-wrap:anywhere] text-lg font-bold leading-tight">
                {{ game.name }}
            </h2>
        </div>

        <div class="p-3">
            <p class="truncate text-xs text-slate-400">
                {{ game.types?.map((type) => type.name).join(', ') || 'Jeu vidéo' }}
            </p>
            <p v-if="launchersLabel" class="mt-1 truncate text-xs font-medium text-slate-200">
                <span class="sr-only">Launchers disponibles : </span>
                {{ launchersLabel }}
            </p>
            <p class="mt-2 text-xs text-slate-400">
                {{ game.available_keys_count }} {{ game.available_keys_count === 1 ? 'offre' : 'offres' }}
            </p>
            <!-- Le prix CheapShark n'est barré que s'il est battu : sinon, un
                 prix barré plus bas que le prix affiché tromperait l'acheteur. -->
            <div class="mt-2 flex items-baseline justify-between gap-2">
                <span
                    v-if="discount !== null"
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
            <p
                v-if="serviceFee && hasPrice(game.lowest_key_price)"
                class="mt-1 text-right text-[11px] text-slate-400"
                data-test="card-fee-note"
            >
                + frais de service
            </p>
        </div>
    </Link>
</template>
