<script setup>
import FormField from '@/Components/FormField.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import GuestLayout from '@/Layouts/GuestLayout.vue';
import { Head, useForm } from '@inertiajs/vue3';

const props = defineProps({
    email: {
        type: String,
        required: true,
    },
    token: {
        type: String,
        required: true,
    },
});

const form = useForm({
    token: props.token,
    email: props.email,
    password: '',
    password_confirmation: '',
});

const submit = () => {
    form.post(route('password.store'), {
        onFinish: () => form.reset('password', 'password_confirmation'),
    });
};
</script>

<template>
    <GuestLayout
        title="Nouveau mot de passe"
        description="Choisissez un mot de passe long et aléatoire."
    >
        <Head title="Nouveau mot de passe" />

        <form class="space-y-5" @submit.prevent="submit">
            <FormField
                id="email"
                v-model="form.email"
                label="Adresse e-mail"
                type="email"
                :error="form.errors.email"
                required
                autocomplete="username"
            />

            <FormField
                id="password"
                v-model="form.password"
                label="Nouveau mot de passe"
                type="password"
                :error="form.errors.password"
                required
                autofocus
                autocomplete="new-password"
            />

            <FormField
                id="password_confirmation"
                v-model="form.password_confirmation"
                label="Confirmer le mot de passe"
                type="password"
                :error="form.errors.password_confirmation"
                required
                autocomplete="new-password"
            />

            <PrimaryButton class="w-full" :disabled="form.processing">
                Enregistrer le mot de passe
            </PrimaryButton>
        </form>
    </GuestLayout>
</template>
