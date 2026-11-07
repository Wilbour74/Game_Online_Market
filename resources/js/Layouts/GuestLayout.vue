<script setup>
import FlashMessages from '@/Components/Account/FlashMessages.vue';
import GgLogo from '@/Components/Account/GgLogo.vue';
import KeyTicket from '@/Components/Account/KeyTicket.vue';
import { Link } from '@inertiajs/vue3';

defineProps({
    title: {
        type: String,
        required: true,
    },
    description: {
        type: String,
        default: null,
    },
});

const promises = [
    'Clé affichée dès le paiement',
    'Vendeurs validés par ggdeals',
    'Aucune commission pour les vendeurs',
];
</script>

<template>
    <div
        class="gg-theme min-h-screen lg:grid lg:grid-cols-[minmax(0,5fr)_minmax(0,7fr)]"
    >
        <aside
            class="relative hidden overflow-hidden bg-gg-lime p-10 text-gg-bg lg:sticky lg:top-0 lg:flex lg:h-screen lg:flex-col xl:p-14"
        >
            <span
                aria-hidden="true"
                class="pointer-events-none absolute -bottom-40 -right-10 select-none font-gg-display text-[32rem] font-bold leading-none text-gg-lime-deep"
            >
                gg
            </span>

            <Link
                href="/"
                class="relative -m-1 flex w-fit min-h-11 items-center rounded-md p-1 gg-focus-dark"
                aria-label="ggdeals, retour au site"
            >
                <GgLogo on-lime />
            </Link>

            <div class="relative my-auto max-w-md py-8">
                <p
                    class="font-gg-display text-5xl font-bold leading-[1.02] tracking-tight xl:text-6xl"
                >
                    Vos jeux, clé en main.
                </p>

                <KeyTicket
                    class="mt-8 -rotate-2"
                    notch-class="bg-gg-lime"
                    label="Votre clé"
                    code="7GQ2K-•••••-•••••"
                    caption="Disponible après paiement"
                />
            </div>

            <ul class="relative space-y-1 text-sm font-medium">
                <li v-for="promise in promises" :key="promise">
                    {{ promise }}
                </li>
            </ul>
        </aside>

        <div class="flex min-h-screen min-w-0 flex-col">
            <header class="bg-gg-lime px-4 pb-6 pt-3 text-gg-bg sm:px-6 lg:hidden">
                <div class="flex items-center justify-between gap-3">
                    <Link
                        href="/"
                        class="-m-1 flex min-h-11 items-center rounded-md p-1 gg-focus-dark"
                        aria-label="ggdeals, retour au site"
                    >
                        <GgLogo on-lime />
                    </Link>
                </div>
                <p
                    class="mt-3 font-gg-display text-3xl font-bold leading-tight tracking-tight"
                >
                    Vos jeux, clé en main.
                </p>
            </header>

            <div class="hidden justify-end px-10 pt-6 lg:flex">
                <Link href="/" class="gg-link">Retour au site</Link>
            </div>

            <main
                class="mx-auto flex w-full max-w-md flex-1 flex-col px-4 py-8 sm:px-6 lg:justify-center lg:py-10"
            >
                <FlashMessages class="mb-6" />

                <h1
                    class="font-gg-display text-3xl font-bold tracking-tight text-gg-ink"
                >
                    {{ title }}
                </h1>
                <p v-if="description" class="mt-2 text-sm text-gg-soft">
                    {{ description }}
                </p>

                <div class="mt-8">
                    <slot />
                </div>

                <div
                    v-if="$slots.footer"
                    class="mt-6 flex flex-wrap items-center gap-x-2 border-t border-gg-border pt-4 text-sm text-gg-soft"
                >
                    <slot name="footer" />
                </div>
            </main>
        </div>
    </div>
</template>
