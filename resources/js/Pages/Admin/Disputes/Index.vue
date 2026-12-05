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
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';

defineProps({
    disputes: {
        type: Object,
        required: true,
    },
    view: {
        type: String,
        required: true,
    },
    stripe_ready: {
        type: Boolean,
        required: true,
    },
});

const TABS = [
    { value: 'a-traiter', label: 'À trancher', query: {} },
    { value: 'traites', label: 'Traités', query: { vue: 'traites' } },
];

const selected = ref(null);
const mode = ref(null);
const refunding = ref(false);

const rejectForm = useForm({ reason: '' });
const replaceForm = useForm({ code: '' });
const requestForm = useForm({ note: '' });

const open = (dispute, action) => {
    selected.value = dispute;
    mode.value = action;

    // Pas `reset()` : après un envoi réussi, Inertia prend les dernières valeurs pour défauts.
    rejectForm.reason = '';
    replaceForm.code = '';
    requestForm.note = '';

    for (const form of [rejectForm, replaceForm, requestForm]) {
        form.clearErrors();
    }
};

const close = () => {
    mode.value = null;
};

const submit = (form, url) => {
    form.post(url, { preserveScroll: true, onSuccess: close });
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
        description="Les signalements contestés par le vendeur, échus sans réponse, ou sur le stock ggdeals."
    >
        <Notice v-if="!stripe_ready" tone="wait">
            Stripe n’est pas configuré sur cet environnement : le remboursement est indisponible
            et un litige ne passe jamais à « Remboursé » sans remboursement réel.
        </Notice>

        <nav aria-label="Vue des litiges" class="flex gap-2">
            <Link
                v-for="tab in TABS"
                :key="tab.value"
                :href="route('admin.disputes.index', tab.query)"
                class="gg-focus inline-flex min-h-11 items-center rounded-md border px-4 text-sm"
                :class="
                    view === tab.value
                        ? 'border-gg-lime bg-gg-raised font-medium text-gg-lime'
                        : 'border-gg-border text-gg-soft hover:bg-gg-raised hover:text-gg-ink'
                "
                :aria-current="view === tab.value ? 'page' : undefined"
            >
                {{ tab.label }}
            </Link>
        </nav>

        <EmptyState
            v-if="disputes.data.length === 0"
            :title="view === 'traites' ? 'Aucun litige traité' : 'Aucun litige à trancher'"
            :description="
                view === 'traites'
                    ? null
                    : 'Les litiges contestés, échus ou du stock ggdeals apparaissent ici.'
            "
        />

        <template v-else>
            <ul class="space-y-6" aria-label="Liste des litiges">
                <li v-for="dispute in disputes.data" :key="dispute.id">
                    <p
                        v-if="!dispute.is_resolved && (dispute.is_contested || dispute.is_expired || dispute.is_stock)"
                        class="mb-2 text-xs font-medium text-gg-wait"
                    >
                        <template v-if="dispute.is_contested">Contesté par le vendeur</template>
                        <template v-else-if="dispute.is_expired && stripe_ready && !dispute.is_stock">Échéance dépassée : remboursement automatique à la prochaine heure</template>
                        <template v-else-if="dispute.is_expired">Échéance dépassée : à traiter par un administrateur.</template>
                        <template v-else>Stock ggdeals : un admin répond</template>
                    </p>

                    <DisputeCard :dispute="dispute" viewer="admin">
                        <template v-if="dispute.can_arbitrate" #actions>
                            <button type="button" class="gg-btn-primary" @click="open(dispute, 'refund')">
                                Rembourser
                                <span class="sr-only">l’acheteur de {{ dispute.game_name }}</span>
                            </button>
                            <SecondaryButton
                                v-if="dispute.is_stock"
                                @click="open(dispute, 'replace')"
                            >
                                Remplacer la clé
                                <span class="sr-only">de {{ dispute.game_name }}</span>
                            </SecondaryButton>
                            <SecondaryButton v-else @click="open(dispute, 'request')">
                                Demander un remplacement
                                <span class="sr-only">pour {{ dispute.game_name }}</span>
                            </SecondaryButton>
                            <SecondaryButton @click="open(dispute, 'reject')">
                                Rejeter
                                <span class="sr-only">le signalement de {{ dispute.game_name }}</span>
                            </SecondaryButton>
                        </template>
                    </DisputeCard>
                </li>
            </ul>

            <Pagination :paginator="disputes" />
        </template>

        <ConfirmModal
            :show="mode === 'refund'"
            title="Rembourser l’acheteur"
            confirm-label="Rembourser"
            :disabled="refunding"
            @close="close"
            @confirm="refund"
        >
            <p class="break-words">
                {{ selected?.game_name }} : remboursement Stripe partiel de
                <strong class="text-gg-ink">{{ formatCurrency(selected?.refund_amount) }}</strong>,
                le montant de la ligne.
            </p>
            <p v-if="!stripe_ready" class="text-gg-danger">
                Stripe n’est pas configuré ici : le remboursement sera refusé et le litige restera
                en cours.
            </p>
        </ConfirmModal>

        <ConfirmModal
            :show="mode === 'reject'"
            title="Rejeter le signalement"
            confirm-label="Rejeter le signalement"
            :disabled="rejectForm.processing"
            @close="close"
            @confirm="submit(rejectForm, selected.urls.reject)"
        >
            <p class="break-words">
                {{ selected?.game_name }} : le motif est lu par l’acheteur et par le vendeur.
            </p>

            <div>
                <label for="rejet-motif" class="block font-medium text-gg-ink">Motif du rejet</label>
                <textarea
                    id="rejet-motif"
                    v-model="rejectForm.reason"
                    rows="4"
                    maxlength="1000"
                    class="mt-1 block w-full rounded-md border-gg-field bg-gg-raised text-gg-ink placeholder-gg-faint focus:border-gg-lime focus:ring-gg-lime"
                    :aria-invalid="rejectForm.errors.reason ? 'true' : undefined"
                    :aria-describedby="rejectForm.errors.reason ? errorId('rejet-motif') : undefined"
                />
                <InputError class="mt-1" field-id="rejet-motif" :message="rejectForm.errors.reason" />
            </div>
        </ConfirmModal>

        <ConfirmModal
            :show="mode === 'replace'"
            title="Remplacer la clé"
            confirm-label="Remplacer la clé"
            :danger="false"
            :disabled="replaceForm.processing"
            @close="close"
            @confirm="submit(replaceForm, selected.urls.replace)"
        >
            <p class="break-words">
                {{ selected?.game_name }} : clé du stock ggdeals. Le nouveau code remplace celui de la
                commande #{{ selected?.order_id }} et doit être inédit sur la plateforme.
            </p>

            <FormField
                id="admin-litige-code"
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
            :show="mode === 'request'"
            title="Demander un remplacement"
            confirm-label="Demander le remplacement"
            :danger="false"
            :disabled="requestForm.processing"
            @close="close"
            @confirm="submit(requestForm, selected.urls.request_replacement)"
        >
            <p class="break-words">
                {{ selected?.game_name }} : {{ selected?.seller_name }} reçoit 72 h pour remplacer la
                clé. Sans réponse, l’acheteur est remboursé automatiquement.
            </p>

            <div>
                <label for="remplacement-note" class="block font-medium text-gg-ink">
                    Message pour le vendeur (facultatif)
                </label>
                <textarea
                    id="remplacement-note"
                    v-model="requestForm.note"
                    rows="3"
                    maxlength="1000"
                    class="mt-1 block w-full rounded-md border-gg-field bg-gg-raised text-gg-ink placeholder-gg-faint focus:border-gg-lime focus:ring-gg-lime"
                    :aria-invalid="requestForm.errors.note ? 'true' : undefined"
                    :aria-describedby="requestForm.errors.note ? errorId('remplacement-note') : undefined"
                />
                <InputError class="mt-1" field-id="remplacement-note" :message="requestForm.errors.note" />
            </div>
        </ConfirmModal>
    </AccountLayout>
</template>
