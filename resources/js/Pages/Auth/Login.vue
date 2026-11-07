<script setup>
import Notice from '@/Components/Account/Notice.vue';
import Checkbox from '@/Components/Checkbox.vue';
import FormField from '@/Components/FormField.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import GuestLayout from '@/Layouts/GuestLayout.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';

defineProps({
    canResetPassword: {
        type: Boolean,
    },
    status: {
        type: String,
    },
});

const form = useForm({
    email: '',
    password: '',
    remember: false,
});

const submit = () => {
    form.post(route('login'), {
        onFinish: () => form.reset('password'),
    });
};
</script>

<template>
    <GuestLayout
        title="Connexion"
        description="Retrouvez vos commandes et vos clés."
    >
        <Head title="Connexion" />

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

            <FormField
                id="password"
                v-model="form.password"
                label="Mot de passe"
                type="password"
                :error="form.errors.password"
                required
                autocomplete="current-password"
            >
                <template v-if="canResetPassword" #after>
                    <Link :href="route('password.request')" class="gg-link">
                        Mot de passe oublié ?
                    </Link>
                </template>
            </FormField>

            <label class="flex min-h-11 w-fit items-center gap-3">
                <Checkbox name="remember" v-model:checked="form.remember" />
                <span class="text-sm text-gg-soft">Rester connecté</span>
            </label>

            <PrimaryButton class="w-full" :disabled="form.processing">
                Se connecter
            </PrimaryButton>
        </form>

        <template #footer>
            <span>Pas encore de compte ?</span>
            <Link :href="route('register')" class="gg-link">
                Créer un compte
            </Link>
        </template>
    </GuestLayout>
</template>
