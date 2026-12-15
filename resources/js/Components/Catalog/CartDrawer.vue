<script setup>
import OrderTotals from '@/Components/Catalog/OrderTotals.vue';
import { useCartStore } from '@/stores/cart';
import { formatCurrency } from '@/utils/format';
import { Link, usePage } from '@inertiajs/vue3';
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue';

const props = defineProps({
    open: {
        type: Boolean,
        default: false,
    },
});

const emit = defineEmits(['close']);
const cart = useCartStore();
const page = usePage();
// Durée partagée par le serveur (`reservation_minutes`) : jamais écrite en dur ici.
const reservation = computed(() =>
    page.props.reservation_minutes ? `pendant ${page.props.reservation_minutes} minutes` : 'pendant la durée de réservation',
);
// Panier encore inconnu : ne pas l'annoncer vide avant la réponse du serveur.
const isLoading = computed(() => cart.loading && cart.items.length === 0);
const isUnknown = computed(() => cart.loadFailed && cart.items.length === 0);
const closeButton = ref(null);
let previousFocus = null;

const retry = () => {
    // Le bouton « Réessayer » disparaît pendant le chargement : garder le focus dans le tiroir.
    closeButton.value?.focus();
    cart.load();
};

watch(
    () => props.open,
    async (open) => {
        if (open) {
            previousFocus = document.activeElement;
            document.body.style.overflow = 'hidden';
            await nextTick();
            closeButton.value?.focus();
            return;
        }

        document.body.style.overflow = '';
        previousFocus?.focus?.();
    },
);

onBeforeUnmount(() => {
    document.body.style.overflow = '';
});
</script>

<template>
    <div
        v-if="open"
        class="fixed inset-0 z-50 flex justify-end bg-black/70"
        @click.self="emit('close')"
        @keydown.esc.stop.prevent="emit('close')"
    >
        <section
            id="panier"
            role="dialog"
            aria-modal="true"
            aria-labelledby="cart-title"
            class="flex h-full w-full max-w-md flex-col border-l border-white/10 bg-[#15171e] text-white shadow-2xl"
        >
            <header class="flex items-center justify-between border-b border-white/10 px-5 py-4">
                <div>
                    <h2 id="cart-title" class="text-xl font-bold">Mon panier</h2>
                    <p class="mt-1 text-sm text-slate-400">
                        <template v-if="isLoading">Chargement…</template>
                        <template v-else-if="isUnknown">Contenu indisponible</template>
                        <template v-else>{{ cart.count }} {{ cart.count === 1 ? 'clé' : 'clés' }}</template>
                    </p>
                </div>
                <button
                    ref="closeButton"
                    type="button"
                    class="rounded-lg border border-white/10 px-3 py-2 text-sm text-slate-200 hover:bg-white/5 focus-visible:outline focus-visible:outline-2 focus-visible:outline-lime-400"
                    @click="emit('close')"
                >
                    Fermer
                </button>
            </header>

            <p v-if="cart.error" role="alert" class="mx-4 mt-4 rounded-lg border border-red-400/30 bg-red-950/30 p-3 text-sm text-red-200">
                {{ cart.error }}
            </p>

            <div v-if="cart.items.length > 0" class="min-h-0 flex-1 overflow-y-auto p-4">
                <ul class="space-y-3">
                    <li
                        v-for="item in cart.items"
                        :key="item.offerId"
                        class="flex gap-3 rounded-xl border border-white/5 bg-[#1c1f28] p-3"
                    >
                        <img
                            v-if="item.gameImage"
                            :src="item.gameImage"
                            :alt="`Couverture de ${item.gameName}`"
                            class="h-16 w-20 shrink-0 rounded-md object-cover"
                        />
                        <div
                            v-else
                            class="h-16 w-20 shrink-0 rounded-md bg-gradient-to-br from-violet-950 to-slate-900"
                            aria-hidden="true"
                        />
                        <div class="min-w-0 flex-1">
                            <Link
                                :href="route('games.show', item.gameId)"
                                class="line-clamp-2 font-semibold text-slate-100 hover:text-lime-300"
                                @click="emit('close')"
                            >
                                {{ item.gameName }}
                            </Link>
                            <p class="mt-1 truncate text-xs text-slate-300">
                                <span class="sr-only">Launcher : </span>{{ item.launcherLabel }}
                            </p>
                            <p v-if="item.available" class="mt-1 truncate text-xs text-slate-400">Vendu par {{ item.seller }}</p>
                            <p v-else class="mt-1 text-xs font-medium text-amber-300">Cette offre n’est plus disponible</p>
                            <p v-if="item.available" class="mt-2 font-gg-mono font-bold text-lime-400">{{ formatCurrency(item.price) }}</p>
                        </div>
                        <button
                            type="button"
                            class="self-start rounded-md px-2 py-1 text-xs text-slate-400 hover:bg-white/5 hover:text-white focus-visible:outline focus-visible:outline-2 focus-visible:outline-lime-400"
                            :aria-label="`Retirer ${item.gameName} du panier`"
                            @click="cart.removeOffer(item.offerId)"
                        >
                            Retirer
                        </button>
                    </li>
                </ul>
            </div>

            <div v-else-if="isLoading" class="flex flex-1 items-center justify-center px-6 text-center">
                <p role="status" class="text-sm text-slate-400">Chargement du panier…</p>
            </div>

            <div v-else-if="isUnknown" class="flex flex-1 flex-col items-center justify-center px-6 text-center">
                <p class="text-lg font-semibold">Impossible d’afficher ton panier</p>
                <button
                    type="button"
                    class="mt-5 rounded-lg bg-lime-400 px-5 py-3 font-semibold text-[#151710] hover:bg-lime-300 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-lime-400"
                    @click="retry"
                >
                    Réessayer
                </button>
            </div>

            <div v-else class="flex flex-1 flex-col items-center justify-center px-6 text-center">
                <p class="text-lg font-semibold">Ton panier est vide</p>
                <p class="mt-2 text-sm text-slate-400">Ajoute une clé depuis les offres d’un jeu.</p>
                <Link
                    :href="route('games.index')"
                    class="mt-5 rounded-lg bg-lime-400 px-5 py-3 font-semibold text-[#151710] hover:bg-lime-300"
                    @click="emit('close')"
                >
                    Voir les jeux
                </Link>
            </div>

            <footer v-if="cart.items.length > 0" class="space-y-3 border-t border-white/10 p-5">
                <OrderTotals
                    :subtotal="cart.subtotal"
                    :savings="cart.savings"
                    :service-fee="cart.serviceFee"
                    :total="cart.total"
                    subtotal-label="Sous-total des offres"
                />
                <p class="text-xs leading-relaxed text-slate-400">
                    Les offres seront revérifiées avant paiement et réservées {{ reservation }}. Aucune commande ne sera créée avant la confirmation du paiement par Stripe.
                </p>
                <Link
                    :href="route('warranty')"
                    class="inline-flex min-h-11 items-center text-sm font-medium text-lime-300 underline underline-offset-4 hover:text-lime-200"
                    @click="emit('close')"
                >
                    Garantie ggdeals incluse
                </Link>
                <Link
                    :href="route('cart.checkout')"
                    :aria-disabled="cart.hasUnavailable || cart.loading ? 'true' : undefined"
                    class="block w-full rounded-lg bg-lime-400 px-4 py-3 text-center font-bold text-[#151710] transition hover:bg-lime-300"
                    :class="{ 'pointer-events-none opacity-50': cart.hasUnavailable || cart.loading }"
                    @click="(event) => {
                        if (cart.hasUnavailable || cart.loading) {
                            event.preventDefault();
                            return;
                        }

                        emit('close');
                    }"
                >
                    {{ cart.authenticated ? 'Continuer vers le paiement' : 'Se connecter pour continuer' }}
                </Link>
                <Link
                    v-if="!cart.authenticated"
                    :href="route('register')"
                    class="block text-center text-sm font-medium text-lime-300 underline underline-offset-4 hover:text-lime-200"
                    @click="emit('close')"
                >
                    Créer un compte
                </Link>
                <button
                    type="button"
                    class="w-full rounded-lg border border-white/10 px-4 py-2 text-sm text-slate-300 hover:bg-white/5"
                    @click="cart.clear()"
                >
                    Vider le panier
                </button>
            </footer>
        </section>
    </div>
</template>
