<script setup>
import GgLogo from '@/Components/Account/GgLogo.vue';
import KeyTicket from '@/Components/Account/KeyTicket.vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps({
    status: {
        type: Number,
        required: true,
    },
});

const MESSAGES = {
    403: {
        title: 'Accès refusé',
        description: "Votre compte n'a pas accès à cette page.",
        caption: 'Accès non autorisé',
    },
    404: {
        title: 'Page introuvable',
        description: "Cette page n'existe pas, ou elle a été déplacée.",
        caption: 'Clé introuvable',
    },
    405: {
        title: 'Action impossible',
        description: "Cette action n'est pas disponible depuis cette page.",
        caption: 'Action non disponible',
    },
    419: {
        title: 'Session expirée',
        description: 'Votre session a expiré. Rechargez la page, puis réessayez.',
        caption: 'Session expirée',
        retry: true,
    },
    429: {
        title: 'Trop de tentatives',
        description: 'Patientez un instant, puis réessayez.',
        caption: 'Trop de tentatives',
        retry: true,
    },
    500: {
        title: 'Une erreur est survenue',
        description:
            "Quelque chose s'est mal passé de notre côté. Réessayez dans un instant.",
        caption: 'Erreur du serveur',
        retry: true,
    },
    503: {
        title: 'Service indisponible',
        description:
            'ggdeals est momentanément indisponible. Revenez dans quelques minutes.',
        caption: 'Maintenance en cours',
        retry: true,
    },
};

const message = computed(() => MESSAGES[props.status] ?? MESSAGES[500]);

const page = usePage();
const user = computed(() => page.props.auth?.user ?? null);

const reload = () => window.location.reload();
</script>

<template>
    <Head :title="message.title" />

    <div class="gg-theme flex min-h-screen flex-col">
        <header class="px-4 py-3 sm:px-8">
            <Link
                href="/"
                class="gg-focus -m-1 flex w-fit min-h-11 items-center rounded-md p-1"
                aria-label="ggdeals, retour au site"
            >
                <GgLogo />
            </Link>
        </header>

        <main
            class="mx-auto grid w-full max-w-5xl flex-1 content-center items-center gap-12 px-4 pb-16 pt-6 sm:px-8 lg:grid-cols-2"
        >
            <div>
                <p class="font-gg-mono text-sm text-gg-lime">
                    Erreur {{ status }}
                </p>
                <h1
                    class="mt-3 font-gg-display text-4xl font-bold leading-tight tracking-tight sm:text-5xl"
                >
                    {{ message.title }}
                </h1>
                <p class="mt-4 max-w-md text-gg-soft">
                    {{ message.description }}
                </p>

                <div class="mt-8 flex flex-wrap gap-3">
                    <button
                        v-if="message.retry"
                        type="button"
                        class="gg-btn-primary"
                        @click="reload"
                    >
                        Réessayer
                    </button>

                    <Link
                        href="/"
                        :class="
                            message.retry
                                ? 'gg-btn-secondary'
                                : 'gg-btn-primary'
                        "
                    >
                        Retour à l'accueil
                    </Link>

                    <Link
                        v-if="user"
                        :href="route('profile.edit')"
                        class="gg-btn-secondary"
                    >
                        Mon compte
                    </Link>
                    <Link
                        v-else
                        :href="route('login')"
                        class="gg-btn-secondary"
                    >
                        Se connecter
                    </Link>
                </div>
            </div>

            <div class="relative hidden lg:block" aria-hidden="true">
                <span
                    class="pointer-events-none absolute -top-40 right-0 select-none font-gg-display text-[12rem] font-bold leading-none text-gg-surface"
                >
                    {{ status }}
                </span>

                <KeyTicket
                    class="relative -rotate-2 border border-gg-border"
                    :label="`Code ${status}`"
                    :code="`${status}-•••••-•••••`"
                    :caption="message.caption"
                />
            </div>
        </main>
    </div>
</template>
