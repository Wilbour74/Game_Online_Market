<script setup>
import { Link } from '@inertiajs/vue3';

const linkClass =
    'inline-flex min-h-11 items-center rounded-md px-2 underline underline-offset-4 transition hover:text-white focus-visible:outline focus-visible:outline-2 focus-visible:outline-lime-400';
</script>

<template>
    <footer class="border-t border-white/10 bg-[#111217] text-slate-400">
        <div
            class="mx-auto flex max-w-screen-2xl flex-wrap items-center justify-between gap-x-6 gap-y-2 px-4 py-4 text-sm"
        >
            <p>ggdeals · des clés de jeux garanties</p>

            <nav aria-label="Pied de page">
                <ul class="flex flex-wrap items-center gap-x-2">
                    <li>
                        <Link :href="route('warranty')" :class="linkClass">
                            Garantie ggdeals
                        </Link>
                    </li>
                    <li>
                        <Link :href="route('terms')" :class="linkClass">
                            CGV
                        </Link>
                    </li>
                    <li>
                        <Link :href="route('games.index')" :class="linkClass">
                            Catalogue
                        </Link>
                    </li>
                    <li>
                        <Link :href="route('surprise.index')" :class="linkClass">
                            Surprends-moi
                        </Link>
                    </li>
                </ul>
            </nav>
        </div>
    </footer>
</template>
