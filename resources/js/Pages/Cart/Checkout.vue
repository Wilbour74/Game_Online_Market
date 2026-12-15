<script setup>
import FlashMessages from '@/Components/Account/FlashMessages.vue';
import PublicNavbar from '@/Components/Catalog/PublicNavbar.vue';
import SiteFooter from '@/Components/Catalog/SiteFooter.vue';
import Checkbox from '@/Components/Checkbox.vue';
import OrderTotals from '@/Components/Catalog/OrderTotals.vue';
import InputError from '@/Components/InputError.vue';
import { useCartStore } from '@/stores/cart';
import { formatCurrency } from '@/utils/format';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps({
    cart: {
        type: Object,
        required: true,
    },
    waiver: {
        type: Object,
        required: true,
    },
});

const page = usePage();
const reservation = computed(() =>
    page.props.reservation_minutes ? `pendant ${page.props.reservation_minutes} minutes` : 'pendant la durée de réservation',
);

// Le tiroir modifie le panier sans visite Inertia : on recharge le récapitulatif.
// Panier vidé, le serveur renvoie au catalogue : le tiroir se ferme avant.
const cartStore = useCartStore();
cartStore.$onAction(({ name, after }) => {
    if (name !== 'removeOffer' && name !== 'clear') {
        return;
    }

    after(() => {
        if (cartStore.error) {
            return;
        }

        if (cartStore.count === 0) {
            cartStore.isOpen = false;
        }

        router.reload();
    });
});

const form = useForm({
    accepted: false,
    // Version du texte affiche : le serveur refuse un texte devenu obsolete.
    waiver: { version: props.waiver.version },
});

const pay = () => {
    // `aria-disabled` laisse le bouton focusable : on bloque l'envoi ici.
    if (!form.accepted || form.processing) {
        return;
    }

    form.post(route('cart.payment.start'));
};
</script>

<template>
    <Head title="Récapitulatif de commande" />
    <PublicNavbar />

    <main class="min-h-screen bg-[#111217] px-4 py-10 text-white">
        <section class="mx-auto max-w-3xl rounded-2xl border border-white/10 bg-[#15171e] p-6 sm:p-8">
            <FlashMessages class="mb-6" />
            <p class="text-sm font-semibold uppercase tracking-wide text-lime-400">Récapitulatif</p>
            <h1 class="mt-2 text-3xl font-bold">Confirmer le panier</h1>
            <p class="mt-3 text-slate-300">
                Aucune commande ne sera créée avant la confirmation du paiement par Stripe.
            </p>

            <ul class="mt-6 divide-y divide-white/10">
                <li v-for="item in cart.items" :key="item.offerId" class="flex items-center justify-between gap-4 py-4">
                    <div class="flex min-w-0 items-center gap-3">
                        <img
                            v-if="item.gameImage"
                            :src="item.gameImage"
                            :alt="`Couverture de ${item.gameName}`"
                            class="h-14 w-20 rounded-md object-cover"
                        />
                        <div class="min-w-0">
                            <p class="truncate font-semibold">{{ item.gameName }}</p>
                            <p class="mt-1 text-sm text-slate-400">
                                <span class="text-slate-200"><span class="sr-only">Launcher : </span>{{ item.launcherLabel }}</span>
                                · Vendu par {{ item.seller }}
                            </p>
                        </div>
                    </div>
                    <span class="shrink-0 font-gg-mono font-bold text-lime-400">{{ formatCurrency(item.price) }}</span>
                </li>
            </ul>

            <OrderTotals
                class="mt-4"
                :subtotal="cart.subtotal"
                :savings="cart.savings"
                :service-fee="cart.service_fee"
                :total="cart.total"
                large
            />
            <p class="mt-2 text-xs text-slate-400">
                Le total final est affiché avant paiement, sans surprise : c’est le montant que Stripe te demandera.
            </p>

            <p class="mt-4 text-sm text-slate-300">
                <Link :href="route('warranty')" class="inline-flex min-h-11 items-center font-semibold text-lime-400 underline decoration-lime-400/40 underline-offset-4 hover:text-lime-300">
                    Garantie ggdeals incluse
                </Link>
                <span class="text-slate-400">: une clé qui ne marche pas est remboursée ou remplacée.</span>
            </p>

            <p class="mt-2 text-sm leading-relaxed text-slate-400">
                Les offres seront revérifiées et réservées {{ reservation }}. Si tu annules le paiement, ton panier restera disponible.
            </p>

            <form novalidate @submit.prevent="pay">
                <div class="mt-6 rounded-lg border border-white/10 p-4">
                    <div class="flex items-start gap-3">
                        <Checkbox
                            id="withdrawal-waiver"
                            v-model:checked="form.accepted"
                            class="mt-0.5 shrink-0"
                            :aria-invalid="!!form.errors.accepted"
                            :aria-describedby="form.errors.accepted ? 'withdrawal-waiver-erreur' : undefined"
                        />
                        <label for="withdrawal-waiver" class="text-sm leading-relaxed text-slate-200">
                            {{ waiver.text }}
                        </label>
                    </div>
                    <a
                        v-if="waiver.warranty_url"
                        :href="waiver.warranty_url"
                        class="gg-link mt-2 ml-8 inline-block"
                    >
                        Ce qui est couvert
                    </a>
                    <InputError
                        :message="form.errors.accepted"
                        field-id="withdrawal-waiver"
                        class="mt-2 ml-8"
                    />
                    <p v-if="form.errors['waiver.version']" role="alert" class="mt-2 ml-8 text-sm text-gg-danger">
                        {{ form.errors['waiver.version'] }}
                    </p>
                </div>

                <button
                    type="submit"
                    class="mt-4 w-full rounded-lg bg-lime-400 px-4 py-3 font-bold text-[#151710] transition"
                    :class="form.processing
                        ? 'cursor-wait opacity-50'
                        : form.accepted
                            ? 'hover:bg-lime-300'
                            : 'cursor-not-allowed opacity-50'"
                    :aria-disabled="!form.accepted || form.processing ? 'true' : undefined"
                    :aria-describedby="form.accepted ? undefined : 'pay-disabled-reason'"
                >
                    {{ form.processing ? 'Redirection vers Stripe…' : 'Payer avec Stripe' }}
                </button>
                <p v-if="!form.accepted" id="pay-disabled-reason" class="mt-2 text-sm text-slate-400">
                    Coche la case ci-dessus pour activer le paiement.
                </p>
                <p class="mt-2 text-sm text-slate-400">
                    En payant, tu acceptes les
                    <Link :href="route('terms')" class="gg-link">conditions générales de vente</Link>.
                </p>
            </form>
            <p v-if="form.errors.message" role="alert" class="mt-3 text-sm text-red-300">
                {{ form.errors.message }}
            </p>
            <Link :href="route('games.index')" class="mt-5 block text-center text-sm text-slate-400 underline hover:text-white">
                Retourner aux jeux
            </Link>
        </section>
    </main>

    <SiteFooter />
</template>
