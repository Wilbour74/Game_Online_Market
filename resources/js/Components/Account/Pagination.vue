<script setup>
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps({
    paginator: {
        type: Object,
        required: true,
    },
});

// Les libelles fournis par Laravel dependent de la langue du serveur.
const items = computed(() => {
    const links = props.paginator.links ?? [];

    return links.map((link, index) => {
        let label = link.label;

        if (index === 0) {
            label = 'Précédent';
        } else if (index === links.length - 1) {
            label = 'Suivant';
        }

        return { ...link, label };
    });
});

const baseClass =
    'inline-flex min-h-11 min-w-11 items-center justify-center rounded-md border px-3 text-sm';
</script>

<template>
    <nav
        v-if="paginator.last_page > 1"
        aria-label="Pagination"
        class="flex flex-wrap items-center gap-2"
    >
        <template v-for="(item, index) in items" :key="index">
            <Link
                v-if="item.url"
                :href="item.url"
                preserve-scroll
                class="gg-focus"
                :class="[
                    baseClass,
                    item.active
                        ? 'border-gg-lime bg-gg-lime font-medium text-gg-bg'
                        : 'border-gg-border text-gg-ink hover:bg-gg-raised',
                ]"
                :aria-current="item.active ? 'page' : undefined"
            >
                {{ item.label }}
            </Link>
            <span
                v-else
                class="border-gg-border text-gg-faint"
                :class="baseClass"
            >
                {{ item.label }}
            </span>
        </template>
    </nav>
</template>
