<script setup>
import FormField from '@/Components/FormField.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import { Link, router, useForm } from '@inertiajs/vue3';

const props = defineProps({
    profile: {
        type: Object,
        required: true,
    },
    backHref: {
        type: String,
        required: true,
    },
    nextHref: {
        type: String,
        required: true,
    },
});

const form = useForm({ iban: '' });

const submit = () => {
    // Un IBAN déjà enregistré n'est jamais renvoyé en clair : sans nouvelle
    // saisie, on le garde et on passe à l'étape suivante.
    if (form.iban.trim() === '' && props.profile.iban_masked) {
        router.visit(props.nextHref);

        return;
    }

    form.post(route('profile.seller-request.step', 3), { preserveScroll: true });
};
</script>

<template>
    <form class="space-y-6" novalidate @submit.prevent="submit">
        <p class="text-sm text-gg-soft">
            Tes gains te seront versés sur ce compte. Ton IBAN est chiffré, et n'est jamais affiché en entier.
        </p>

        <p
            v-if="profile.iban_masked"
            class="rounded-md border border-gg-border bg-gg-raised px-4 py-3 text-sm text-gg-ink"
            data-test="iban-masked"
        >
            IBAN enregistré :
            <span class="font-gg-mono">{{ profile.iban_masked }}</span>
            <span class="block text-gg-faint">Saisis-en un nouveau seulement pour le remplacer.</span>
        </p>

        <FormField
            id="iban"
            v-model="form.iban"
            label="IBAN"
            type="text"
            autocomplete="off"
            spellcheck="false"
            :required="!profile.iban_masked"
            :error="form.errors.iban"
        >
            <template #after>
                <p class="mt-2 text-sm text-gg-faint">Exemple : FR76 3000 6000 0112 3456 7890 189</p>
            </template>
        </FormField>

        <div class="flex flex-wrap justify-between gap-3">
            <Link :href="backHref" class="gg-btn-secondary">Retour</Link>
            <PrimaryButton :disabled="form.processing">Continuer</PrimaryButton>
        </div>
    </form>
</template>
