<script setup>
import ActivationSteps from '@/Components/Account/ActivationSteps.vue';
import PublicNavbar from '@/Components/Catalog/PublicNavbar.vue';
import SiteFooter from '@/Components/Catalog/SiteFooter.vue';
import { Head, Link } from '@inertiajs/vue3';

defineProps({
    launcher: {
        type: Object,
        required: true,
    },
    // Tous les launchers, dans l'ordre d'affichage.
    launchers: {
        type: Array,
        required: true,
    },
});
</script>

<template>
    <Head :title="`Activer une clé sur ${launcher.label}`" />
    <PublicNavbar />

    <main class="gg-theme min-h-screen py-8 sm:py-10">
        <div class="mx-auto max-w-2xl px-4">
            <h1
                class="font-gg-display text-2xl font-bold sm:text-3xl"
                tabindex="-1"
            >
                Activer une clé sur {{ launcher.label }}
            </h1>
            <p class="mt-2 text-sm text-gg-soft">
                Suis ces étapes après ton achat. Ta clé s’affiche dans le détail de ta commande, avec ce même guide.
            </p>

            <nav aria-label="Guides par launcher" class="mt-6">
                <ul class="flex flex-wrap gap-2">
                    <li v-for="item in launchers" :key="item.value">
                        <Link
                            :href="route('activation.show', { launcher: item.value })"
                            :aria-current="item.value === launcher.value ? 'page' : undefined"
                            class="gg-focus inline-flex min-h-11 items-center rounded-md border px-3 text-sm"
                            :class="
                                item.value === launcher.value
                                    ? 'border-gg-lime font-semibold text-gg-lime'
                                    : 'border-gg-border text-gg-soft hover:text-gg-ink'
                            "
                        >
                            {{ item.label }}
                        </Link>
                    </li>
                </ul>
            </nav>

            <section
                class="mt-6 rounded-lg border border-gg-border bg-gg-surface p-5 sm:p-6"
                :aria-label="`Guide d’activation ${launcher.label}`"
            >
                <ActivationSteps
                    :launcher="launcher.value"
                    :launcher-label="launcher.label"
                />
            </section>

            <Link
                :href="route('games.index')"
                class="gg-focus mt-6 inline-block text-sm text-gg-soft underline underline-offset-4 hover:text-gg-ink"
            >
                Retour au catalogue
            </Link>
        </div>
    </main>

    <SiteFooter />
</template>
