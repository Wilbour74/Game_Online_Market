<script setup>
import CartDrawer from '@/Components/Catalog/CartDrawer.vue';
import { useCartStore } from '@/stores/cart';
import { Link, usePage } from '@inertiajs/vue3';
import { computed, onMounted } from 'vue';

const cart = useCartStore();
const page = usePage();
const isGamesPage = computed(() => page.url.startsWith('/games'));
const isSurprisePage = computed(() => page.url.startsWith('/surprise'));
const user = computed(() => page.props.auth?.user);

onMounted(() => cart.load());
</script>

<template>
    <header class="sticky top-0 z-40 border-b border-white/10 bg-[#111217]/95 text-white backdrop-blur">
        <div class="mx-auto flex h-16 max-w-screen-2xl items-center justify-between gap-4 px-4">
            <Link href="/" class="flex min-h-11 items-center gap-2 rounded-md focus-visible:outline focus-visible:outline-2 focus-visible:outline-lime-400">
                <span class="grid h-8 w-8 place-items-center rounded-md bg-lime-400 font-gg-display text-sm font-bold text-[#111217]" aria-hidden="true">gg</span>
                <!-- Sous 640 px, le nom cède sa place aux liens ; il reste lu par les lecteurs d’écran. -->
                <span class="sr-only font-gg-display text-lg font-bold sm:not-sr-only">ggdeals</span>
            </Link>

            <nav aria-label="Navigation principale" class="flex h-full items-center gap-1 sm:gap-3">
                <Link
                    href="/"
                    class="hidden min-h-11 items-center rounded-md px-3 text-sm text-slate-300 sm:flex transition hover:text-white focus-visible:outline focus-visible:outline-2 focus-visible:outline-lime-400"
                >
                    Accueil
                </Link>
                <Link
                    :href="route('games.index')"
                    :aria-current="isGamesPage ? 'page' : undefined"
                    class="flex min-h-11 items-center rounded-md px-3 text-sm transition hover:text-lime-300 focus-visible:outline focus-visible:outline-2 focus-visible:outline-lime-400"
                    :class="isGamesPage ? 'font-semibold text-lime-400' : 'text-slate-300'"
                >
                    Jeux
                </Link>
                <Link
                    :href="route('surprise.index')"
                    :aria-current="isSurprisePage ? 'page' : undefined"
                    class="flex min-h-11 items-center rounded-md px-3 text-sm transition hover:text-lime-300 focus-visible:outline focus-visible:outline-2 focus-visible:outline-lime-400"
                    :class="isSurprisePage ? 'font-semibold text-lime-400' : 'text-slate-300'"
                >
                    Surprends-moi
                </Link>
                <Link
                    v-if="!user"
                    :href="route('login')"
                    class="hidden min-h-11 items-center rounded-md px-2 text-sm text-slate-300 transition hover:text-white focus-visible:outline focus-visible:outline-2 focus-visible:outline-lime-400 sm:inline-flex"
                >
                    Se connecter
                </Link>
                <button
                    type="button"
                    class="relative flex min-h-11 items-center gap-2 rounded-lg border border-white/10 px-3 text-sm font-semibold text-slate-100 transition hover:border-lime-400/50 hover:bg-white/5 focus-visible:outline focus-visible:outline-2 focus-visible:outline-lime-400"
                    aria-controls="panier"
                    :aria-expanded="cart.isOpen ? 'true' : 'false'"
                    @click="cart.isOpen = true"
                >
                    <span>Panier</span>
                    <span
                        class="grid h-5 min-w-5 place-items-center rounded-full bg-lime-400 px-1 text-xs font-bold text-[#111217]"
                        aria-label="Nombre d’articles"
                    >
                        {{ cart.count }}
                    </span>
                </button>
            </nav>
        </div>
    </header>

    <CartDrawer :open="cart.isOpen" @close="cart.isOpen = false" />
</template>
