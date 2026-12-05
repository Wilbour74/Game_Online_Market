<script setup>
import FormField from '@/Components/FormField.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import GuestLayout from '@/Layouts/GuestLayout.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';

const form = useForm({
    firstname: '',
    lastname: '',
    email: '',
    password: '',
    password_confirmation: '',
});

const submit = () => {
    form.post(route('register'), {
        onFinish: () => form.reset('password', 'password_confirmation'),
    });
};
</script>

<template>
    <GuestLayout
        title="Créer un compte"
        description="Quelques informations, et tes prochaines clés sont à portée de main."
    >
        <Head title="Créer un compte" />

        <form class="space-y-5" @submit.prevent="submit">
            <div class="grid gap-5 sm:grid-cols-2">
                <FormField
                    id="firstname"
                    v-model="form.firstname"
                    label="Prénom"
                    type="text"
                    :error="form.errors.firstname"
                    required
                    autofocus
                    autocomplete="given-name"
                />

                <FormField
                    id="lastname"
                    v-model="form.lastname"
                    label="Nom"
                    type="text"
                    :error="form.errors.lastname"
                    required
                    autocomplete="family-name"
                />
            </div>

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
                label="Mot de passe"
                type="password"
                :error="form.errors.password"
                required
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

            <p class="text-sm text-gg-soft">
                En créant ton compte, tu acceptes les
                <Link :href="route('terms')" class="gg-link">conditions générales de vente</Link>.
            </p>

            <PrimaryButton class="w-full" :disabled="form.processing">
                Créer mon compte
            </PrimaryButton>
        </form>

        <template #footer>
            <span>Déjà inscrit ?</span>
            <Link :href="route('login')" class="gg-link">Se connecter</Link>
        </template>
    </GuestLayout>
</template>
