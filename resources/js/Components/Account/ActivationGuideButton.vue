<script setup>
import ActivationSteps from '@/Components/Account/ActivationSteps.vue';
import Modal from '@/Components/Modal.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import { Link } from '@inertiajs/vue3';
import { ref, useId } from 'vue';

defineProps({
    launcher: {
        type: String,
        required: true,
    },
    launcherLabel: {
        type: String,
        required: true,
    },
    code: {
        type: String,
        default: null,
    },
    gameName: {
        type: String,
        required: true,
    },
});

const open = ref(false);
const titleId = useId();
const trigger = ref(null);

const close = () => {
    open.value = false;
    // Le focus revient au bouton d'ouverture.
    trigger.value?.$el?.focus?.();
};
</script>

<template>
    <div>
        <SecondaryButton
            ref="trigger"
            aria-haspopup="dialog"
            :aria-expanded="open"
            @click="open = true"
        >
            Comment activer ?
            <span class="sr-only">{{ gameName }} sur {{ launcherLabel }}</span>
        </SecondaryButton>

        <Modal :show="open" max-width="lg" :labelledby="titleId" @close="close">
            <div class="p-6">
                <h2
                    :id="titleId"
                    class="font-gg-display text-lg font-semibold text-gg-ink"
                >
                    Activer {{ gameName }} sur {{ launcherLabel }}
                </h2>

                <div class="mt-4">
                    <ActivationSteps
                        :launcher="launcher"
                        :launcher-label="launcherLabel"
                        :code="code"
                        :game-name="gameName"
                    />
                </div>

                <div class="mt-6 flex flex-col-reverse gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <Link
                        :href="route('activation.show', { launcher })"
                        class="gg-focus text-sm text-gg-soft underline underline-offset-4 hover:text-gg-ink"
                    >
                        Voir le guide {{ launcherLabel }} en page complète
                    </Link>
                    <SecondaryButton @click="close">Fermer</SecondaryButton>
                </div>
            </div>
        </Modal>
    </div>
</template>
