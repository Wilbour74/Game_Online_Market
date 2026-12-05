<script setup>
import Notice from '@/Components/Account/Notice.vue';
import Panel from '@/Components/Account/Panel.vue';
import StepProgress from '@/Components/Account/StepProgress.vue';
import AccountLayout from '@/Layouts/AccountLayout.vue';
import { Head, Link } from '@inertiajs/vue3';
import SellerStepCommitments from './Partials/SellerStepCommitments.vue';
import SellerStepIdentity from './Partials/SellerStepIdentity.vue';
import SellerStepPayment from './Partials/SellerStepPayment.vue';
import SellerStepType from './Partials/SellerStepType.vue';

defineProps({
    step: {
        type: Number,
        required: true,
    },
    // Dernière étape que le brouillon permet d'ouvrir.
    furthest: {
        type: Number,
        required: true,
    },
    status: {
        type: String,
        default: null,
    },
    // Vendeur déjà approuvé qui complète son profil.
    completing: {
        type: Boolean,
        default: false,
    },
    rejection_reason: {
        type: String,
        default: null,
    },
    profile: {
        type: Object,
        required: true,
    },
});

const STEPS = ['Type de compte', 'Identité', 'Paiement', 'Engagements'];

const stepHref = (number) => route('profile.seller-request.create', { etape: number });
</script>

<template>
    <Head title="Devenir vendeur" />

    <AccountLayout
        :title="completing ? 'Compléter mon profil vendeur' : 'Devenir vendeur'"
        :description="
            completing
                ? 'Ton rôle est conservé. Il manque quelques informations pour continuer à ajouter des clés.'
                : 'Quatre étapes pour vendre tes clés. Ton brouillon est enregistré à chaque étape.'
        "
    >
        <Notice v-if="rejection_reason" tone="error" data-test="rejection">
            Ta précédente demande a été refusée. Motif : {{ rejection_reason }}
        </Notice>

        <Panel v-if="status === 'pending'" title="Demande en attente">
            <p class="text-sm text-gg-soft">
                Ton dossier est complet. Un administrateur l'examine : tu seras prévenu de sa décision sur ton profil.
            </p>
            <Link :href="route('profile.edit')" class="gg-btn-secondary mt-4">Retour à mon profil</Link>
        </Panel>

        <template v-else>
            <StepProgress
                :steps="STEPS"
                :current="step"
                :furthest="furthest"
                :href="stepHref"
            />

            <Panel :title="STEPS[step - 1]">
                <SellerStepType v-if="step === 1" :key="'type'" :profile="profile" />
                <SellerStepIdentity
                    v-else-if="step === 2"
                    :key="'identity'"
                    :profile="profile"
                    :back-href="stepHref(1)"
                />
                <SellerStepPayment
                    v-else-if="step === 3"
                    :key="'payment'"
                    :profile="profile"
                    :back-href="stepHref(2)"
                    :next-href="stepHref(4)"
                />
                <SellerStepCommitments
                    v-else
                    :key="'commitments'"
                    :profile="profile"
                    :completing="completing"
                    :back-href="stepHref(3)"
                />
            </Panel>
        </template>
    </AccountLayout>
</template>
