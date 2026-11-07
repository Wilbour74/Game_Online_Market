<script setup>
import FormField from '@/Components/FormField.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import { Link, useForm, usePage } from '@inertiajs/vue3';

defineProps({
    mustVerifyEmail: {
        type: Boolean,
    },
    status: {
        type: String,
    },
});

const user = usePage().props.auth.user;

const form = useForm({
    firstname: user.firstname ?? '',
    lastname: user.lastname ?? '',
    email: user.email,
});
</script>

<template>
    <section>
        <header>
            <h2 class="font-gg-display text-lg font-semibold text-gg-ink">
                Informations personnelles
            </h2>

            <p class="mt-1 text-sm text-gg-soft">
                Modifiez votre prénom, votre nom et votre adresse e-mail.
            </p>
        </header>

        <form
            @submit.prevent="
                form.patch(route('profile.update'), { preserveScroll: true })
            "
            class="mt-6 space-y-6"
        >
            <div class="grid gap-6 sm:grid-cols-2">
                <FormField
                    id="firstname"
                    v-model="form.firstname"
                    label="Prénom"
                    type="text"
                    :error="form.errors.firstname"
                    required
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

            <div v-if="mustVerifyEmail && user.email_verified_at === null">
                <p class="mt-2 text-sm text-gg-ink">
                    Votre adresse e-mail n'est pas vérifiée.
                    <Link
                        :href="route('verification.send')"
                        method="post"
                        as="button"
                        class="gg-link"
                    >
                        Renvoyer l'e-mail de vérification.
                    </Link>
                </p>

                <div
                    v-show="status === 'verification-link-sent'"
                    class="mt-2 text-sm font-medium text-gg-lime"
                >
                    Un nouveau lien de vérification vient de vous être envoyé.
                </div>
            </div>

            <div class="flex items-center gap-4">
                <PrimaryButton :disabled="form.processing">
                    Enregistrer
                </PrimaryButton>
            </div>
        </form>
    </section>
</template>
