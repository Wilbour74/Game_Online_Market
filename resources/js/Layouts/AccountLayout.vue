<script>
// Le chargement initial garde le focus du navigateur : seules les visites
// suivantes le déplacent sur le titre.
let initialLoad = true;
</script>

<script setup>
import FlashMessages from '@/Components/Account/FlashMessages.vue';
import GgLogo from '@/Components/Account/GgLogo.vue';
import SellerProfileBanner from '@/Components/Account/SellerProfileBanner.vue';
import NotificationBell from '@/Components/Account/NotificationBell.vue';
import { Link, usePage } from '@inertiajs/vue3';
import { computed, onMounted, ref } from 'vue';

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

const page = usePage();

const user = computed(() => page.props.auth.user);

const sections = [
    {
        title: 'Mon compte',
        roles: ['user', 'seller', 'admin'],
        links: [
            { label: 'Mon profil', name: 'profile.edit', match: 'profile.edit' },
            {
                label: 'Mes commandes',
                name: 'profile.orders.index',
                match: 'profile.orders.*',
            },
            {
                label: 'Mes signalements',
                name: 'profile.reports.index',
                match: 'profile.reports.*',
            },
        ],
    },
    {
        title: 'Vendeur',
        roles: ['seller', 'admin'],
        links: [
            {
                label: 'Mes clés',
                name: 'seller.keys.index',
                match: 'seller.keys.*',
            },
            { label: 'Statistiques', name: 'seller.stats', match: 'seller.stats' },
            {
                label: 'Litiges',
                name: 'seller.disputes.index',
                match: 'seller.disputes.*',
                count: 'seller',
            },
        ],
    },
    {
        title: 'Administration',
        roles: ['admin'],
        links: [
            {
                label: 'Tableau de bord',
                name: 'admin.dashboard',
                match: 'admin.dashboard',
            },
            {
                label: 'Utilisateurs',
                name: 'admin.users.index',
                match: 'admin.users.*',
            },
            {
                label: 'Commandes',
                name: 'admin.orders.index',
                match: 'admin.orders.*',
            },
            { label: 'Offres', name: 'admin.keys.index', match: 'admin.keys.*' },
            {
                label: 'Litiges',
                name: 'admin.disputes.index',
                match: 'admin.disputes.*',
                count: 'admin',
            },
        ],
    },
];

// Un admin n'a l'espace vendeur que s'il est aussi vendeur approuvé.
const canSell = computed(
    () => user.value?.role === 'seller' || user.value?.seller_status === 'approved',
);

const visibleSections = computed(() =>
    sections.filter(
        (section) =>
            section.roles.includes(user.value?.role) &&
            (section.title !== 'Vendeur' || canSell.value),
    ),
);

// Pastille « (n) » des litiges : ceux qui attendent le vendeur, ou l'admin.
const linkLabel = (link) => {
    const count = link.count ? (page.props.dispute_counts?.[link.count] ?? null) : null;

    return count === null ? link.label : `${link.label} (${count})`;
};

const menuOpen = ref(false);

const heading = ref(null);

onMounted(() => {
    if (!initialLoad) {
        heading.value?.focus({ preventScroll: true });
    }

    initialLoad = false;
});
</script>

<template>
    <div class="gg-theme min-h-screen">
        <a
            href="#contenu"
            class="sr-only focus:not-sr-only focus:absolute focus:left-4 focus:top-4 focus:z-50 focus:rounded-md focus:bg-gg-lime focus:px-4 focus:py-3 focus:text-gg-bg"
        >
            Aller au contenu
        </a>

        <header
            class="sticky top-0 z-30 border-b border-gg-border bg-gg-surface"
        >
            <div
                class="mx-auto flex h-16 max-w-7xl items-center justify-between gap-3 px-4 sm:px-6 lg:px-8"
            >
                <Link
                    :href="route('profile.edit')"
                    class="gg-focus -m-1 flex min-h-11 items-center rounded-md p-1"
                >
                    <GgLogo />
                </Link>

                <div class="flex min-w-0 items-center gap-2 sm:gap-4">
                    <NotificationBell />

                    <Link
                        href="/"
                        class="gg-focus hidden min-h-11 shrink-0 items-center rounded-md px-2 text-sm text-gg-soft hover:text-gg-ink sm:inline-flex"
                    >
                        Accueil du site
                    </Link>

                    <span class="hidden truncate text-sm text-gg-soft md:block">
                        {{ user?.name }}
                    </span>

                    <Link
                        :href="route('logout')"
                        method="post"
                        as="button"
                        class="gg-focus hidden min-h-11 shrink-0 items-center rounded-md border border-gg-border px-4 text-sm text-gg-ink hover:bg-gg-raised sm:inline-flex"
                    >
                        Se déconnecter
                    </Link>

                    <button
                        type="button"
                        class="gg-focus inline-flex min-h-11 min-w-11 items-center justify-center rounded-md border border-gg-border px-4 text-sm text-gg-ink hover:bg-gg-raised lg:hidden"
                        aria-controls="menu-compte"
                        :aria-expanded="menuOpen"
                        @click="menuOpen = !menuOpen"
                    >
                        {{ menuOpen ? 'Fermer' : 'Menu' }}
                    </button>
                </div>
            </div>
        </header>

        <div
            class="mx-auto grid max-w-7xl grid-cols-1 gap-6 px-4 py-6 sm:px-6 lg:grid-cols-[14rem_minmax(0,1fr)] lg:gap-8 lg:px-8 lg:py-8"
        >
            <nav
                id="menu-compte"
                aria-label="Espace personnel"
                class="lg:block"
                :class="menuOpen ? 'block' : 'hidden'"
            >
                <div class="space-y-6 lg:sticky lg:top-24">
                    <div
                        v-for="section in visibleSections"
                        :key="section.title"
                    >
                        <p class="px-3 text-xs font-medium text-gg-faint">
                            {{ section.title }}
                        </p>

                        <ul class="mt-2 space-y-1">
                            <li v-for="link in section.links" :key="link.name">
                                <Link
                                    :href="route(link.name)"
                                    class="gg-focus flex min-h-11 items-center rounded-md px-3 text-sm"
                                    :class="
                                        route().current(link.match)
                                            ? 'bg-gg-raised font-medium text-gg-lime'
                                            : 'text-gg-soft hover:bg-gg-raised hover:text-gg-ink'
                                    "
                                    :aria-current="
                                        route().current(link.match)
                                            ? 'page'
                                            : undefined
                                    "
                                >
                                    {{ linkLabel(link) }}
                                </Link>
                            </li>
                        </ul>
                    </div>

                    <div class="border-t border-gg-border pt-4 sm:hidden">
                        <p class="truncate px-3 text-sm text-gg-ink">
                            {{ user?.name }}
                        </p>
                        <p class="truncate px-3 text-sm text-gg-faint">
                            {{ user?.email }}
                        </p>

                        <Link
                            href="/"
                            class="gg-focus mt-2 flex min-h-11 w-full items-center rounded-md px-3 text-sm text-gg-soft hover:bg-gg-raised hover:text-gg-ink"
                        >
                            Accueil du site
                        </Link>

                        <Link
                            :href="route('logout')"
                            method="post"
                            as="button"
                            class="gg-focus flex min-h-11 w-full items-center rounded-md px-3 text-sm text-gg-soft hover:bg-gg-raised hover:text-gg-ink"
                        >
                            Se déconnecter
                        </Link>
                    </div>
                </div>
            </nav>

            <main
                id="contenu"
                tabindex="-1"
                class="min-w-0 scroll-mt-20 focus:outline-none"
            >
                <FlashMessages class="sticky top-20 z-20 mb-4" />

                <SellerProfileBanner class="mb-4" />

                <div
                    class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between"
                >
                    <div class="min-w-0">
                        <h1
                            ref="heading"
                            tabindex="-1"
                            class="break-words font-gg-display text-2xl font-bold text-gg-ink focus:outline-none sm:text-3xl"
                        >
                            {{ title }}
                        </h1>
                        <p v-if="description" class="mt-1 text-sm text-gg-soft">
                            {{ description }}
                        </p>
                    </div>

                    <slot name="actions" />
                </div>

                <div class="mt-6 space-y-6">
                    <slot />
                </div>
            </main>
        </div>
    </div>
</template>
