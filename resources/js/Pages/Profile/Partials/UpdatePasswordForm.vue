<script setup>
import FormField from '@/Components/FormField.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import { useForm } from '@inertiajs/vue3';

const form = useForm({
    current_password: '',
    password: '',
    password_confirmation: '',
});

const updatePassword = () => {
    form.put(route('password.update'), {
        preserveScroll: true,
        onSuccess: () => form.reset(),
        onError: () => {
            if (form.errors.password) {
                form.reset('password', 'password_confirmation');
            }
            if (form.errors.current_password) {
                form.reset('current_password');
            }
        },
    });
};
</script>

<template>
    <section>
        <header>
            <h2 class="font-gg-display text-lg font-semibold text-gg-ink">
                Modifier le mot de passe
            </h2>

            <p class="mt-1 text-sm text-gg-soft">
                Choisissez un mot de passe long et aléatoire pour protéger votre
                compte.
            </p>
        </header>

        <form @submit.prevent="updatePassword" class="mt-6 space-y-6">
            <FormField
                id="current_password"
                v-model="form.current_password"
                label="Mot de passe actuel"
                type="password"
                :error="form.errors.current_password"
                autocomplete="current-password"
            />

            <FormField
                id="password"
                v-model="form.password"
                label="Nouveau mot de passe"
                type="password"
                :error="form.errors.password"
                autocomplete="new-password"
            />

            <FormField
                id="password_confirmation"
                v-model="form.password_confirmation"
                label="Confirmer le mot de passe"
                type="password"
                :error="form.errors.password_confirmation"
                autocomplete="new-password"
            />

            <div class="flex items-center gap-4">
                <PrimaryButton :disabled="form.processing">Enregistrer</PrimaryButton>
            </div>
        </form>
    </section>
</template>
