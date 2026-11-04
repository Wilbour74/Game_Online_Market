<script setup>
import ConfirmModal from '@/Components/Account/ConfirmModal.vue';
import Notice from '@/Components/Account/Notice.vue';
import EmptyState from '@/Components/Account/EmptyState.vue';
import Pagination from '@/Components/Account/Pagination.vue';
import SearchFilter from '@/Components/Account/SearchFilter.vue';
import SelectInput from '@/Components/Account/SelectInput.vue';
import DangerButton from '@/Components/DangerButton.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import AccountLayout from '@/Layouts/AccountLayout.vue';
import { formatDate } from '@/utils/format';
import { ROLE_OPTIONS, roleLabel, sellerStatusLabel } from '@/utils/labels';
import { Head, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

defineProps({
    users: {
        type: Object,
        required: true,
    },
    filters: {
        type: Object,
        required: true,
    },
    pending_seller_requests: {
        type: Number,
        required: true,
    },
});

const page = usePage();
const currentUserId = computed(() => page.props.auth.user.id);

const selected = ref(null);
const dialog = ref(null); // role | suspension | seller
const open = ref(false);

const roleForm = useForm({ role: '' });
const suspensionForm = useForm({ suspended: false });
const sellerForm = useForm({ decision: '' });

const close = () => {
    open.value = false;
};

const show = (name, user) => {
    selected.value = user;
    dialog.value = name;
    open.value = true;
};

const options = { preserveScroll: true, onSuccess: close };

const openRole = (user) => {
    roleForm.clearErrors();
    roleForm.role = user.role;
    show('role', user);
};

const submitRole = () => {
    roleForm.patch(route('admin.users.role', selected.value.id), options);
};

const openSuspension = (user) => {
    suspensionForm.clearErrors();
    suspensionForm.suspended = !user.suspended;
    show('suspension', user);
};

const submitSuspension = () => {
    suspensionForm.patch(
        route('admin.users.suspension', selected.value.id),
        options,
    );
};

const openSeller = (user, decision) => {
    sellerForm.clearErrors();
    sellerForm.decision = decision;
    show('seller', user);
};

const submitSeller = () => {
    sellerForm.patch(
        route('admin.users.seller-request', selected.value.id),
        options,
    );
};
</script>

<template>
    <Head title="Utilisateurs" />

    <AccountLayout title="Utilisateurs">
        <Notice v-if="pending_seller_requests > 0" tone="wait">
            Demandes vendeur en attente :
            <span class="font-gg-mono">{{ pending_seller_requests }}</span>
        </Notice>

        <SearchFilter
            route-name="admin.users.index"
            label="Rechercher un utilisateur"
            :search="filters.search"
        />

        <EmptyState
            v-if="users.data.length === 0"
            title="Aucun utilisateur"
            :description="
                filters.search
                    ? 'Aucun utilisateur ne correspond à la recherche.'
                    : null
            "
        />

        <template v-else>
            <ul class="space-y-3">
                <li
                    v-for="user in users.data"
                    :key="user.id"
                    class="flex flex-col gap-4 rounded-lg border border-gg-border bg-gg-surface p-4 xl:flex-row xl:items-center xl:justify-between"
                >
                    <div class="min-w-0">
                        <p class="break-words font-medium text-gg-ink">
                            {{ user.name }}
                        </p>
                        <p class="break-all text-sm text-gg-faint">
                            {{ user.email }}
                        </p>

                        <p class="mt-2 flex flex-wrap gap-2 text-xs">
                            <span
                                class="rounded-full border border-gg-border px-2.5 py-0.5 text-gg-soft"
                            >
                                {{ roleLabel(user.role) }}
                            </span>
                            <span
                                v-if="user.seller_status === 'pending'"
                                class="rounded-full border border-gg-wait px-2.5 py-0.5 text-gg-wait"
                            >
                                {{ sellerStatusLabel(user.seller_status) }}
                            </span>
                            <span
                                v-if="user.suspended"
                                class="rounded-full border border-gg-danger px-2.5 py-0.5 text-gg-danger"
                            >
                                Suspendu
                            </span>
                            <span
                                v-if="user.anonymized"
                                class="rounded-full border border-gg-border px-2.5 py-0.5 text-gg-soft"
                            >
                                Anonymisé
                            </span>
                            <span class="px-1 py-0.5 text-gg-faint">
                                Inscrit le {{ formatDate(user.created_at) }}
                            </span>
                        </p>
                    </div>

                    <div
                        v-if="!user.anonymized"
                        class="flex shrink-0 flex-wrap gap-2"
                    >
                        <template v-if="user.seller_status === 'pending'">
                            <PrimaryButton
                                type="button"
                                @click="openSeller(user, 'approved')"
                            >
                                Approuver
                            </PrimaryButton>
                            <SecondaryButton
                                @click="openSeller(user, 'rejected')"
                            >
                                Refuser
                            </SecondaryButton>
                        </template>

                        <SecondaryButton
                            v-if="user.id !== currentUserId"
                            @click="openRole(user)"
                        >
                            Changer le rôle
                        </SecondaryButton>

                        <SecondaryButton
                            v-if="user.suspended"
                            @click="openSuspension(user)"
                        >
                            Réactiver
                        </SecondaryButton>
                        <DangerButton
                            v-else-if="user.id !== currentUserId"
                            type="button"
                            @click="openSuspension(user)"
                        >
                            Suspendre
                        </DangerButton>
                    </div>
                </li>
            </ul>

            <Pagination :paginator="users" />
        </template>

        <ConfirmModal
            :show="open && dialog === 'role'"
            title="Changer le rôle"
            confirm-label="Confirmer le rôle"
            :danger="false"
            :disabled="roleForm.processing || roleForm.role === selected?.role"
            @close="close"
            @confirm="submitRole"
        >
            <p class="break-words">
                Compte concerné : {{ selected?.name }}. Retirer le rôle vendeur
                n'efface pas ses clés.
            </p>

            <div>
                <InputLabel for="utilisateur-role" value="Nouveau rôle" />
                <SelectInput
                    id="utilisateur-role"
                    v-model="roleForm.role"
                    class="mt-1 block w-full"
                    :options="ROLE_OPTIONS"
                />
                <InputError class="mt-2" :message="roleForm.errors.role" />
            </div>
        </ConfirmModal>

        <ConfirmModal
            :show="open && dialog === 'suspension'"
            :title="
                suspensionForm.suspended
                    ? 'Suspendre ce compte ?'
                    : 'Réactiver ce compte ?'
            "
            :confirm-label="
                suspensionForm.suspended ? 'Suspendre' : 'Réactiver'
            "
            :danger="suspensionForm.suspended"
            :disabled="suspensionForm.processing"
            @close="close"
            @confirm="submitSuspension"
        >
            <p class="break-words">
                <template v-if="suspensionForm.suspended">
                    {{ selected?.name }} sera déconnecté et ne pourra plus se
                    connecter.
                </template>
                <template v-else>
                    {{ selected?.name }} pourra de nouveau se connecter.
                </template>
            </p>
            <InputError :message="suspensionForm.errors.suspended" />
        </ConfirmModal>

        <ConfirmModal
            :show="open && dialog === 'seller'"
            :title="
                sellerForm.decision === 'approved'
                    ? 'Approuver la demande vendeur ?'
                    : 'Refuser la demande vendeur ?'
            "
            :confirm-label="
                sellerForm.decision === 'approved' ? 'Approuver' : 'Refuser'
            "
            :danger="sellerForm.decision !== 'approved'"
            :disabled="sellerForm.processing"
            @close="close"
            @confirm="submitSeller"
        >
            <p class="break-words">
                <template v-if="sellerForm.decision === 'approved'">
                    {{ selected?.name }} obtiendra le rôle vendeur.
                </template>
                <template v-else>
                    La demande de {{ selected?.name }} sera refusée.
                </template>
            </p>
            <InputError :message="sellerForm.errors.decision" />
        </ConfirmModal>
    </AccountLayout>
</template>
