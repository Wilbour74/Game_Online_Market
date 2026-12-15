<script setup>
import FlashMessages from '@/Components/Account/FlashMessages.vue';
import PublicNavbar from '@/Components/Catalog/PublicNavbar.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';

defineProps({
    guestCount: {
        type: Number,
        required: true,
    },
    accountCount: {
        type: Number,
        required: true,
    },
});

const form = useForm({ choice: '' });

const choose = (choice) => {
    form.choice = choice;
    form.post(route('cart.resolve'));
};
</script>

<template>
    <Head title="Choisir quoi faire du panier invité" />
    <PublicNavbar />

    <main class="min-h-screen bg-[#111217] px-4 py-10 text-white">
        <section class="mx-auto max-w-2xl rounded-2xl border border-white/10 bg-[#15171e] p-6 sm:p-8">
            <FlashMessages class="mb-6" />
            <p class="text-sm font-semibold uppercase tracking-wide text-lime-400">Avant le paiement</p>
            <h1 class="mt-2 text-3xl font-bold">Que faire de ton panier hors connexion ?</h1>
            <p class="mt-3 leading-relaxed text-slate-300">
                Choisis si tu veux le supprimer ou transférer ses offres dans le panier de ton compte.
            </p>

            <div class="mt-6 grid gap-4 sm:grid-cols-2">
                <button
                    type="button"
                    class="rounded-xl border border-white/10 bg-white/5 p-5 text-left transition hover:bg-white/10 focus-visible:outline focus-visible:outline-2 focus-visible:outline-lime-400"
                    :disabled="form.processing"
                    @click="choose('discard_guest')"
                >
                    <span class="block font-bold">Vider le panier hors connexion</span>
                    <span class="mt-2 block text-sm text-slate-300">
                        Supprimer {{ guestCount === 1 ? 'son offre' : `ses ${guestCount} offres` }} et garder le panier de ton compte.
                    </span>
                </button>

                <button
                    type="button"
                    class="rounded-xl border border-lime-400/40 bg-lime-400/10 p-5 text-left transition hover:bg-lime-400/20 focus-visible:outline focus-visible:outline-2 focus-visible:outline-lime-400"
                    :disabled="form.processing"
                    @click="choose('transfer_guest')"
                >
                    <span class="block font-bold text-lime-300">Transférer le panier hors connexion</span>
                    <span class="mt-2 block text-sm text-slate-300">
                        Ajouter ses offres au panier du compte
                        <template v-if="accountCount > 0"> ({{ accountCount }} {{ accountCount === 1 ? 'déjà présente' : 'déjà présentes' }})</template>.
                    </span>
                </button>
            </div>

            <p v-if="form.errors.choice" role="alert" class="mt-4 text-sm text-red-300">
                {{ form.errors.choice }}
            </p>
            <Link :href="route('games.index')" class="mt-6 inline-block text-sm text-slate-400 underline hover:text-white">
                Annuler et revenir aux jeux
            </Link>
        </section>
    </main>
</template>
