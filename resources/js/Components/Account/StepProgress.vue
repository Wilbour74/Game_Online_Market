<script setup>
import { Link } from '@inertiajs/vue3';

/*
 * Progression d'un parcours en étapes. Les étapes déjà atteintes (jusqu'à
 * `furthest`) sont des liens : le retour en arrière est toujours possible.
 */
defineProps({
    steps: {
        type: Array,
        required: true,
    },
    current: {
        type: Number,
        required: true,
    },
    furthest: {
        type: Number,
        required: true,
    },
    // Adresse d'une étape, par son numéro.
    href: {
        type: Function,
        required: true,
    },
});
</script>

<template>
    <nav aria-label="Progression de l'inscription vendeur">
        <p class="text-sm font-medium text-gg-ink" data-test="step-counter">
            Étape {{ current }} sur {{ steps.length }}
            <span class="sr-only"> : {{ steps[current - 1] }}</span>
        </p>

        <ol class="mt-3 grid grid-cols-4 gap-2">
            <li
                v-for="(label, index) in steps"
                :key="label"
                :aria-current="current === index + 1 ? 'step' : undefined"
            >
                <component
                    :is="index + 1 <= furthest && index + 1 !== current ? Link : 'div'"
                    :href="index + 1 <= furthest && index + 1 !== current ? href(index + 1) : undefined"
                    class="flex min-h-11 flex-col gap-1 rounded-md border-t-4 px-1 pt-2 text-xs sm:text-sm"
                    :class="[
                        current === index + 1
                            ? 'border-gg-lime font-semibold text-gg-ink'
                            : index + 1 <= furthest
                              ? 'gg-focus border-gg-soft text-gg-soft hover:text-gg-ink'
                              : 'border-gg-border text-gg-faint',
                    ]"
                >
                    <span class="font-gg-mono" aria-hidden="true">{{ index + 1 }}</span>
                    <span class="break-words">
                        {{ label }}
                        <span v-if="index + 1 < current || (index + 1 < furthest && index + 1 !== current)" class="sr-only">(terminée)</span>
                    </span>
                </component>
            </li>
        </ol>
    </nav>
</template>
