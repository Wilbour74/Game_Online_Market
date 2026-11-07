<script setup>
import Notice from '@/Components/Account/Notice.vue';
import FormField from '@/Components/FormField.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import GuestLayout from '@/Layouts/GuestLayout.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';

defineProps({
    status: {
        type: String,
    },
});

const form = useForm({
    email: '',
});

const submit = () => {
    form.post(route('password.email'));
};
</script>

<template>
    <GuestLayout
        title="Mot de passe oublié"
        description="Indiquez votre adresse e-mail : nous vous enverrons un lien pour en choisir un nouveau."
    >
        <Head title="Mot de passe oublié" />

        <Notice v-if="status" class="mb-6">{{ status }}</Notice>

        <form class="space-y-5" @submit.prevent="submit">
            <FormField
                id="email"
                v-model="form.email"
                label="Adresse e-mail"
                type="email"
                :error="form.errors.email"
                required
                autofocus
                autocomplete="username"
            />

            <PrimaryButton class="w-full" :disabled="form.processing">
                Envoyer le lien
            </PrimaryButton>
        </form>

        <template #footer>
            <Link :href="route('login')" class="gg-link">
                Retour à la connexion
            </Link>
        </template>
    </GuestLayout>
</template>
