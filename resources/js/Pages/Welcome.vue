<script setup>
import FlashMessages from '@/Components/Account/FlashMessages.vue';
import GgLogo from '@/Components/Account/GgLogo.vue';
import KeyTicket from '@/Components/Account/KeyTicket.vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

defineProps({
    canLogin: {
        type: Boolean,
    },
    canRegister: {
        type: Boolean,
    },
});

const page = usePage();
const user = computed(() => page.props.auth?.user ?? null);

const steps = [
    {
        title: 'Créez votre compte',
        text: 'Votre profil et toutes vos commandes sont réunis dans un espace personnel.',
    },
    {
        title: 'Votre clé après paiement',
        text: "Chaque clé s'affiche dans le détail de la commande dès qu'elle est payée.",
    },
    {
        title: 'Copiez, activez, jouez',
        text: 'Un bouton copie la clé : il ne reste plus qu’à lancer le jeu.',
    },
];

const sellerPoints = [
    'Demande depuis votre profil, validée par un administrateur',
    'Vos clés, vos prix et vos promotions, modifiables tant que la clé est disponible',
    'Revenus et ventes suivis sur 7, 30 ou 90 jours',
];
</script>

<template>
    <Head title="Clés de jeux, clé en main" />

    <div class="gg-theme min-h-screen">
        <a
            href="#contenu"
            class="sr-only focus:not-sr-only focus:absolute focus:left-4 focus:top-4 focus:z-50 focus:rounded-md focus:bg-gg-bg focus:px-4 focus:py-3 focus:text-gg-ink"
        >
            Aller au contenu
        </a>

        <div class="relative overflow-hidden bg-gg-lime text-gg-bg">
            <span
                aria-hidden="true"
                class="pointer-events-none absolute -bottom-24 -right-6 select-none font-gg-display text-[16rem] font-bold leading-none text-gg-lime-deep lg:-bottom-48 lg:text-[36rem]"
            >
                gg
            </span>

            <header
                class="relative mx-auto flex max-w-6xl items-center justify-between gap-3 px-4 py-3 sm:px-8 sm:py-5"
            >
                <Link
                    href="/"
                    class="gg-focus-dark -m-1 flex min-h-11 items-center rounded-md p-1"
                    aria-label="ggdeals, accueil"
                >
                    <GgLogo on-lime />
                </Link>

                <nav aria-label="Compte" class="flex items-center gap-2">
                    <Link
                        v-if="user"
                        :href="route('profile.edit')"
                        class="gg-btn-on-lime"
                    >
                        Mon compte
                    </Link>
                    <template v-else>
                        <Link
                            v-if="canLogin"
                            :href="route('login')"
                            class="gg-link-on-lime"
                        >
                            Se connecter
                        </Link>
                        <Link
                            v-if="canRegister"
                            :href="route('register')"
                            class="gg-btn-on-lime hidden sm:inline-flex"
                        >
                            Créer un compte
                        </Link>
                    </template>
                </nav>
            </header>

            <div class="relative mx-auto max-w-6xl px-4 sm:px-8">
                <FlashMessages />
            </div>

            <section
                id="contenu"
                class="relative mx-auto grid max-w-6xl scroll-mt-4 items-center gap-10 px-4 pb-20 pt-10 sm:px-8 lg:grid-cols-[minmax(0,7fr)_minmax(0,5fr)] lg:pb-28 lg:pt-16"
            >
                <div>
                    <h1
                        class="font-gg-display text-5xl font-bold leading-[1.02] tracking-tight sm:text-6xl lg:text-7xl"
                    >
                        Vos jeux, clé en main.
                    </h1>

                    <p class="mt-6 max-w-xl text-lg">
                        ggdeals est la marketplace de clés de jeux : vous
                        achetez auprès de vendeurs validés, et votre clé vous
                        attend dans votre espace dès le paiement.
                    </p>

                    <div class="mt-8 flex flex-wrap items-center gap-4">
                        <template v-if="user">
                            <Link
                                :href="route('profile.edit')"
                                class="gg-btn-on-lime"
                            >
                                Mon compte
                            </Link>
                            <Link
                                :href="route('profile.orders.index')"
                                class="gg-link-on-lime"
                            >
                                Mes commandes
                            </Link>
                        </template>
                        <template v-else>
                            <Link
                                v-if="canRegister"
                                :href="route('register')"
                                class="gg-btn-on-lime"
                            >
                                Créer un compte
                            </Link>
                            <Link
                                v-if="canLogin"
                                :href="route('login')"
                                class="gg-link-on-lime"
                            >
                                J'ai déjà un compte
                            </Link>
                        </template>
                    </div>
                </div>

                <KeyTicket
                    class="max-w-md -rotate-2"
                    notch-class="bg-gg-lime"
                    label="Votre clé"
                    code="7GQ2K-•••••-•••••"
                    caption="Disponible après paiement"
                />
            </section>
        </div>

        <main>
            <section
                class="mx-auto max-w-6xl px-4 py-16 sm:px-8 lg:py-24"
                aria-labelledby="titre-etapes"
            >
                <h2
                    id="titre-etapes"
                    class="font-gg-display text-3xl font-bold tracking-tight sm:text-4xl"
                >
                    De la commande à la clé
                </h2>

                <ol class="mt-10 grid gap-8 md:grid-cols-3">
                    <li
                        v-for="(step, index) in steps"
                        :key="step.title"
                        class="border-t border-gg-border pt-5"
                    >
                        <span
                            aria-hidden="true"
                            class="font-gg-mono text-sm text-gg-lime"
                        >
                            0{{ index + 1 }}
                        </span>
                        <h3
                            class="mt-2 font-gg-display text-xl font-semibold"
                        >
                            {{ step.title }}
                        </h3>
                        <p class="mt-2 text-gg-soft">{{ step.text }}</p>
                    </li>
                </ol>
            </section>

            <section
                class="border-y border-gg-border bg-gg-surface"
                aria-labelledby="titre-vendeurs"
            >
                <div
                    class="mx-auto grid max-w-6xl gap-10 px-4 py-16 sm:px-8 lg:grid-cols-2 lg:py-24"
                >
                    <div>
                        <h2
                            id="titre-vendeurs"
                            class="font-gg-display text-3xl font-bold tracking-tight sm:text-4xl"
                        >
                            Vendez vos clés, sans commission.
                        </h2>
                        <p class="mt-4 max-w-md text-gg-soft">
                            ggdeals ne prélève rien sur vos ventes. Vous gardez
                            la main sur vos offres.
                        </p>

                        <div class="mt-8">
                            <Link
                                v-if="user"
                                :href="route('profile.edit')"
                                class="gg-btn-primary"
                            >
                                Mon compte
                            </Link>
                            <Link
                                v-else-if="canRegister"
                                :href="route('register')"
                                class="gg-btn-primary"
                            >
                                Créer un compte
                            </Link>
                        </div>
                    </div>

                    <ul class="divide-y divide-gg-border">
                        <li
                            v-for="point in sellerPoints"
                            :key="point"
                            class="py-4 first:pt-0 last:pb-0"
                        >
                            {{ point }}
                        </li>
                    </ul>
                </div>
            </section>
        </main>

        <footer
            class="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-4 px-4 py-8 sm:px-8"
        >
            <GgLogo />

            <nav aria-label="Pied de page" class="flex flex-wrap items-center gap-x-4">
                <Link :href="route('warranty')" class="gg-link">
                    Garantie ggdeals
                </Link>
                <Link
                    v-if="user"
                    :href="route('profile.edit')"
                    class="gg-link"
                >
                    Mon compte
                </Link>
                <Link v-else-if="canLogin" :href="route('login')" class="gg-link">
                    Se connecter
                </Link>
            </nav>
        </footer>
    </div>
</template>
