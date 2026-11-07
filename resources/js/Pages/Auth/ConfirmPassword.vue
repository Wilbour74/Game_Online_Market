<script setup>
import FormField from '@/Components/FormField.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import GuestLayout from '@/Layouts/GuestLayout.vue';
import { Head, useForm } from '@inertiajs/vue3';

const form = useForm({
    password: '',
});

const submit = () => {
    form.post(route('password.confirm'), {
        onFinish: () => form.reset(),
    });
};
</script>

<template>
    <GuestLayout
        title="Confirmez votre mot de passe"
        description="Cette zone est sécurisée : confirmez votre mot de passe pour continuer."
    >
        <Head title="Confirmation du mot de passe" />

        <form class="space-y-5" @submit.prevent="submit">
            <FormField
                id="password"
                v-model="form.password"
                label="Mot de passe"
                type="password"
                :error="form.errors.password"
                required
                autofocus
                autocomplete="current-password"
            />

            <PrimaryButton class="w-full" :disabled="form.processing">
                Confirmer
            </PrimaryButton>
        </form>
    </GuestLayout>
</template>
