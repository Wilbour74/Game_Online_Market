<script setup>
import Notice from '@/Components/Account/Notice.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import GuestLayout from '@/Layouts/GuestLayout.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps({
    status: {
        type: String,
    },
});

const form = useForm({});

const submit = () => {
    form.post(route('verification.send'));
};

const verificationLinkSent = computed(
    () => props.status === 'verification-link-sent',
);
</script>

<template>
    <GuestLayout
        title="Vérifiez votre adresse e-mail"
        description="Cliquez sur le lien que nous venons de vous envoyer pour activer votre compte."
    >
        <Head title="Vérification de l'adresse e-mail" />

        <Notice v-if="verificationLinkSent" class="mb-6">
            Un nouveau lien de vérification vient de vous être envoyé.
        </Notice>

        <form @submit.prevent="submit">
            <PrimaryButton class="w-full" :disabled="form.processing">
                Renvoyer l'e-mail
            </PrimaryButton>
        </form>

        <template #footer>
            <Link
                :href="route('logout')"
                method="post"
                as="button"
                class="gg-link"
            >
                Se déconnecter
            </Link>
        </template>
    </GuestLayout>
</template>
