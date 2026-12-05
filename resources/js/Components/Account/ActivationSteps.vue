<script setup>
import CopyButton from '@/Components/Account/CopyButton.vue';
import { activationWarning, guideFor } from '@/utils/activationGuides';
import { computed } from 'vue';

const props = defineProps({
    launcher: {
        type: String,
        required: true,
    },
    launcherLabel: {
        type: String,
        required: true,
    },
    // Clé de l'acheteur, à copier à l'étape qui la demande. Sans clé (page
    // publique), l'étape renvoie vers la commande.
    code: {
        type: String,
        default: null,
    },
    gameName: {
        type: String,
        default: null,
    },
});

const steps = computed(() => guideFor(props.launcher)?.steps ?? []);
</script>

<template>
    <div class="space-y-4">
        <ol class="space-y-4" :aria-label="`Étapes d’activation sur ${launcherLabel}`">
            <li
                v-for="(step, index) in steps"
                :key="step.title"
                class="flex gap-3"
            >
                <span
                    class="grid h-7 w-7 shrink-0 place-items-center rounded-full bg-gg-lime font-gg-mono text-sm font-semibold text-gg-bg"
                    aria-hidden="true"
                >
                    {{ index + 1 }}
                </span>
                <div class="min-w-0 flex-1">
                    <p class="font-medium text-gg-ink">
                        <span class="sr-only">Étape {{ index + 1 }} : </span>{{ step.title }}
                    </p>
                    <p class="mt-1 text-sm text-gg-soft">{{ step.text }}</p>

                    <template v-if="step.copyKey">
                        <div
                            v-if="code"
                            class="mt-3 flex flex-col gap-3 rounded-md bg-gg-raised p-3 sm:flex-row sm:items-center sm:justify-between"
                        >
                            <code class="min-w-0 break-all font-gg-mono text-sm text-gg-ink">
                                {{ code }}
                            </code>
                            <CopyButton
                                :value="code"
                                :label="`Copier la clé${gameName ? ` de ${gameName}` : ''}`"
                                class="shrink-0"
                            />
                        </div>
                        <p v-else class="mt-2 text-sm text-gg-faint">
                            Ta clé est dans le détail de ta commande, une fois le paiement validé.
                        </p>
                    </template>
                </div>
            </li>
        </ol>

        <p
            class="rounded-md border border-gg-border bg-gg-raised p-3 text-sm text-gg-soft"
            data-test="activation-warning"
        >
            <strong class="font-semibold text-gg-ink">Garde ta clé pour toi.</strong>
            {{ activationWarning }}
        </p>
    </div>
</template>
