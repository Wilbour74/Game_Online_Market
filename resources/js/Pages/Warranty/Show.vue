<script setup>
import PublicNavbar from '@/Components/Catalog/PublicNavbar.vue';
import SiteFooter from '@/Components/Catalog/SiteFooter.vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps({
    guarantee_days: {
        type: Number,
        required: true,
    },
    respond_within_hours: {
        type: Number,
        required: true,
    },
});

const page = usePage();
const user = computed(() => page.props.auth?.user ?? null);

const covered = [
    'Clé déjà utilisée ou invalide',
    'Mauvais launcher ou mauvaise région',
    'Clé non reçue',
    'Clé révoquée',
];

const notCovered = [
    'Clé activée avec succès',
    'Changement d’avis',
    'Jeu incompatible avec ton ordinateur',
];

const deadlines = computed(() => [
    {
        title: `${props.guarantee_days} jours pour signaler`,
        text: `Tu peux signaler une clé jusqu’à ${props.guarantee_days} jours après le paiement de ta commande.`,
    },
    {
        title: `${props.respond_within_hours} h pour répondre`,
        text: `Le vendeur a ${props.respond_within_hours} h pour répondre à ton signalement. Pour une clé vendue par ggdeals, c’est notre équipe qui répond.`,
    },
    {
        title: 'Remboursement automatique',
        text: 'Sans réponse dans ce délai, tu es remboursé automatiquement.',
    },
]);
</script>

<template>
    <Head title="Garantie ggdeals" />
    <PublicNavbar />

    <main class="gg-theme min-h-screen py-8 sm:py-10">
        <div class="mx-auto max-w-3xl px-4">
            <h1 class="font-gg-display text-2xl font-bold sm:text-3xl" tabindex="-1">
                La garantie ggdeals
            </h1>
            <p class="mt-2 text-gg-soft">
                Chaque clé achetée sur ggdeals est garantie, sans option payante.
                Si elle ne marche pas, tu la signales depuis ta commande.
            </p>

            <div class="mt-8 grid gap-4 sm:grid-cols-2">
                <section
                    aria-labelledby="couvert"
                    class="rounded-lg border border-gg-border bg-gg-surface p-5"
                >
                    <h2 id="couvert" class="font-gg-display text-lg font-semibold text-gg-lime">
                        Ce qui est couvert
                    </h2>
                    <ul class="mt-3 space-y-2 text-sm">
                        <li v-for="item in covered" :key="item" class="flex gap-2">
                            <span aria-hidden="true" class="text-gg-lime">✓</span>
                            <span>{{ item }}</span>
                        </li>
                    </ul>
                </section>

                <section
                    aria-labelledby="non-couvert"
                    class="rounded-lg border border-gg-border bg-gg-surface p-5"
                >
                    <h2 id="non-couvert" class="font-gg-display text-lg font-semibold text-gg-ink">
                        Ce qui n’est pas couvert
                    </h2>
                    <ul class="mt-3 space-y-2 text-sm text-gg-soft">
                        <li v-for="item in notCovered" :key="item" class="flex gap-2">
                            <span aria-hidden="true" class="text-gg-faint">✕</span>
                            <span>{{ item }}</span>
                        </li>
                    </ul>
                </section>
            </div>

            <section
                aria-labelledby="delais"
                class="mt-4 rounded-lg border border-gg-border bg-gg-surface p-5"
            >
                <h2 id="delais" class="font-gg-display text-lg font-semibold">
                    Les délais
                </h2>
                <ol class="mt-3 grid gap-4 sm:grid-cols-3">
                    <li v-for="(item, index) in deadlines" :key="item.title">
                        <p class="font-gg-mono text-sm text-gg-faint">
                            <span class="sr-only">Étape </span>{{ index + 1 }}
                        </p>
                        <p class="mt-1 font-semibold text-gg-ink">{{ item.title }}</p>
                        <p class="mt-1 text-sm text-gg-soft">{{ item.text }}</p>
                    </li>
                </ol>
            </section>

            <section
                aria-labelledby="signaler"
                class="mt-4 rounded-lg border border-gg-border bg-gg-surface p-5"
            >
                <h2 id="signaler" class="font-gg-display text-lg font-semibold">
                    Comment signaler une clé
                </h2>
                <ol class="mt-3 list-decimal space-y-1 pl-5 text-sm text-gg-soft">
                    <li>Vérifie que tu actives la clé sur le bon launcher.</li>
                    <li>
                        Ouvre ta commande et choisis « Signaler un problème » sur la clé
                        concernée.
                    </li>
                    <li>
                        Choisis le motif, décris le problème et, si tu peux, joins une
                        capture du message d’erreur.
                    </li>
                    <li>Suis la réponse dans « Mes signalements », depuis ton compte.</li>
                </ol>
                <p class="mt-4 text-sm text-gg-soft">
                    Ne partage jamais ta clé en dehors de ggdeals : ni sur un forum, ni sur
                    un serveur de discussion, ni dans ta capture.
                </p>

                <div class="mt-4 flex flex-wrap gap-3">
                    <Link
                        v-if="user"
                        :href="route('profile.orders.index')"
                        class="gg-btn-primary"
                    >
                        Voir mes commandes
                    </Link>
                    <Link v-else :href="route('login')" class="gg-btn-primary">
                        Se connecter
                    </Link>
                    <Link
                        :href="route('activation.show', { launcher: 'steam' })"
                        class="gg-btn-secondary"
                    >
                        Guides d’activation
                    </Link>
                </div>
            </section>
        </div>
    </main>

    <SiteFooter />
</template>
