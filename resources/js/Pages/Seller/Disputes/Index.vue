<script setup>
import ConfirmModal from '@/Components/Account/ConfirmModal.vue';
import DisputeCard from '@/Components/Account/DisputeCard.vue';
import EmptyState from '@/Components/Account/EmptyState.vue';
import Notice from '@/Components/Account/Notice.vue';
import Pagination from '@/Components/Account/Pagination.vue';
import FormField from '@/Components/FormField.vue';
import InputError from '@/Components/InputError.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import AccountLayout from '@/Layouts/AccountLayout.vue';
import { errorId } from '@/utils/forms';
import { formatCurrency } from '@/utils/format';
import { Head, router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';

defineProps({
    disputes: {
        type: Object,
        required: true,
    },
    respond_within_hours: {
        type: Number,
        required: true,
    },
    stripe_ready: {
        type: Boolean,
        required: true,
    },
});

const selected = ref(null);
const mode = ref(null);
const refunding = ref(false);

const replaceForm = useForm({ code: '' });
const contestForm = useForm({ message: '' });

const open = (dispute, action) => {
    selected.value = dispute;
    mode.value = action;
    // Pas `reset()` : après un envoi réussi, Inertia prend les dernières valeurs pour défauts.
    replaceForm.code = '';
    replaceForm.clearErrors();
    contestForm.message = '';
    contestForm.clearErrors();
};

const close = () => {
    mode.value = null;
};

const replace = () => {
    replaceForm.post(selected.value.urls.replace, {
        preserveScroll: true,
        onSuccess: close,
    });
};

const contest = () => {
    contestForm.post(selected.value.urls.contest, {
        preserveScroll: true,
        onSuccess: close,
    });
};

const refund = () => {
    router.post(selected.value.urls.refund, {}, {
        preserveScroll: true,
        onStart: () => {
            refunding.value = true;
        },
        onFinish: () => {
            refunding.value = false;
            close();
        },
    });
};
</script>

<template>
    <Head title="Litiges" />

    <AccountLayout
        title="Litiges"
        :description="`Les signalements sur tes clés. Tu as ${respond_within_hours} h pour répondre, sinon l’acheteur est remboursé.`"
    >
        <Notice v-if="!stripe_ready" tone="wait">
            Stripe n’est pas configuré sur cet environnement : le remboursement est indisponible
            pour l’instant. Tu peux remplacer la clé ou contester.
        </Notice>

        <EmptyState
            v-if="disputes.data.length === 0"
            title="Aucun litige"
            description="Quand un acheteur signale l’une de tes clés, le signalement apparaît ici."
        />

        <template v-else>
            <ul class="space-y-6" aria-label="Liste des litiges">
                <li v-for="dispute in disputes.data" :key="dispute.id">
                    <DisputeCard :dispute="dispute" viewer="seller">
                        <template v-if="dispute.can_respond" #actions>
                            <button type="button" class="gg-btn-primary" @click="open(dispute, 'replace')">
                                Remplacer la clé
                                <span class="sr-only">de {{ dispute.game_name }}</span>
                            </button>
                            <SecondaryButton @click="open(dispute, 'refund')">
                                Rembourser
                                <span class="sr-only">l’acheteur de {{ dispute.game_name }}</span>
                            </SecondaryButton>
                            <SecondaryButton @click="open(dispute, 'contest')">
                                Contester
                                <span class="sr-only">le signalement de {{ dispute.game_name }}</span>
                            </SecondaryButton>
                        </template>
                    </DisputeCard>
                </li>
            </ul>

            <Pagination :paginator="disputes" />
        </template>

        <ConfirmModal
            :show="mode === 'replace'"
            title="Remplacer la clé"
            confirm-label="Remplacer la clé"
            :danger="false"
            :disabled="replaceForm.processing"
            @close="close"
            @confirm="replace"
        >
            <p class="break-words">
                {{ selected?.game_name }} : le nouveau code remplace celui de la commande
                #{{ selected?.order_id }}. Il doit être inédit sur la plateforme.
            </p>

            <FormField
                id="litige-code"
                v-model="replaceForm.code"
                label="Nouveau code de la clé"
                type="text"
                autocomplete="off"
                spellcheck="false"
                maxlength="64"
                class="font-gg-mono"
                :error="replaceForm.errors.code"
            />
        </ConfirmModal>

        <ConfirmModal
            :show="mode === 'refund'"
            title="Rembourser l’acheteur"
            confirm-label="Rembourser"
            :disabled="refunding"
            @close="close"
            @confirm="refund"
        >
            <p class="break-words">
                {{ selected?.game_name }} : l’acheteur est remboursé de
                <strong class="text-gg-ink">{{ formatCurrency(selected?.refund_amount) }}</strong>
                par Stripe. Cette vente ne compte plus dans tes statistiques.
            </p>
            <p v-if="!stripe_ready" class="text-gg-danger">
                Stripe n’est pas configuré ici : le remboursement sera refusé et le litige restera
                en cours.
            </p>
        </ConfirmModal>

        <ConfirmModal
            :show="mode === 'contest'"
            title="Contester le signalement"
            confirm-label="Envoyer ma contestation"
            :danger="false"
            :disabled="contestForm.processing"
            @close="close"
            @confirm="contest"
        >
            <p class="break-words">
                {{ selected?.game_name }} : explique ton point de vue. Un administrateur tranche, avec
                l’acheteur et toi dans l’historique.
            </p>

            <div>
                <label for="litige-message" class="block font-medium text-gg-ink">Ton message</label>
                <textarea
                    id="litige-message"
                    v-model="contestForm.message"
                    rows="4"
                    maxlength="1000"
                    class="mt-1 block w-full rounded-md border-gg-field bg-gg-raised text-gg-ink placeholder-gg-faint focus:border-gg-lime focus:ring-gg-lime"
                    :aria-invalid="contestForm.errors.message ? 'true' : undefined"
                    :aria-describedby="contestForm.errors.message ? errorId('litige-message') : undefined"
                />
                <InputError class="mt-1" field-id="litige-message" :message="contestForm.errors.message" />
            </div>
        </ConfirmModal>
    </AccountLayout>
</template>
