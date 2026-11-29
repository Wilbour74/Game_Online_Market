<script setup>
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

// Vendeur approuvé sans profil complet : il garde son rôle, mais ne peut plus
// ajouter de clé. Le parcours lui-même explique déjà la démarche.
const page = usePage();
const visible = computed(
    () =>
        page.props.auth.user?.needs_seller_profile &&
        !route().current('profile.seller-request.*'),
);
</script>

<template>
    <div
        v-if="visible"
        role="region"
        aria-label="Profil vendeur à compléter"
        class="flex flex-col gap-3 rounded-md border border-l-4 border-gg-border border-l-gg-wait bg-gg-raised px-4 py-3 text-sm text-gg-ink sm:flex-row sm:items-center sm:justify-between"
        data-test="seller-profile-banner"
    >
        <p class="min-w-0 break-words">
            <strong class="font-semibold">Complète ton profil vendeur.</strong>
            Tu gardes ton rôle, mais tu ne peux plus ajouter de clé tant que ton
            identité et ton IBAN ne sont pas renseignés.
        </p>

        <Link
            :href="route('profile.seller-request.create')"
            class="gg-btn-primary shrink-0"
        >
            Compléter mon profil
        </Link>
    </div>
</template>
