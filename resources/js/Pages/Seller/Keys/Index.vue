<script setup>
import ConfirmModal from '@/Components/Account/ConfirmModal.vue';
import EmptyState from '@/Components/Account/EmptyState.vue';
import KeyList from '@/Components/Account/KeyList.vue';
import LauncherField from '@/Components/Account/LauncherField.vue';
import Pagination from '@/Components/Account/Pagination.vue';
import RemoveKeyModal from '@/Components/Account/RemoveKeyModal.vue';
import StatusFilter from '@/Components/Account/StatusFilter.vue';
import DangerButton from '@/Components/DangerButton.vue';
import FormField from '@/Components/FormField.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import AccountLayout from '@/Layouts/AccountLayout.vue';
import { KEY_STATUS_OPTIONS } from '@/utils/labels';
import { Head, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import AddKeyForm from './Partials/AddKeyForm.vue';

defineProps({
    keys: {
        type: Object,
        required: true,
    },
    filters: {
        type: Object,
        required: true,
    },
    launchers: {
        type: Array,
        required: true,
    },
});

const selected = ref(null);
const editing = ref(false);
const removing = ref(false);

const editForm = useForm({
    launcher: '',
    price: '',
    promotion: '',
}).transform((data) => ({
    ...data,
    promotion: data.promotion === '' ? null : data.promotion,
}));

const openEdit = (key) => {
    selected.value = key;
    editForm.clearErrors();
    editForm.launcher = key.launcher;
    editForm.price = key.price;
    editForm.promotion = key.promotion ?? '';
    editing.value = true;
};

const update = () => {
    editForm.patch(route('seller.keys.update', selected.value.id), {
        preserveScroll: true,
        onSuccess: () => {
            editing.value = false;
        },
    });
};

const openRemove = (key) => {
    selected.value = key;
    removing.value = true;
};
</script>

<template>
    <Head title="Mes clés" />

    <AccountLayout title="Mes clés">
        <AddKeyForm :launchers="launchers" />

        <StatusFilter
            route-name="seller.keys.index"
            :options="KEY_STATUS_OPTIONS"
            :status="filters.status"
        />

        <EmptyState
            v-if="keys.data.length === 0"
            title="Aucune clé"
            :description="
                filters.status
                    ? 'Aucune clé ne correspond à ce statut.'
                    : 'Ajoutez votre première clé pour la mettre en vente.'
            "
        />

        <template v-else>
            <KeyList :keys="keys.data" label="Liste de mes clés" with-image with-position>
                <template #actions="{ gameKey }">
                    <SecondaryButton @click="openEdit(gameKey)">
                        Modifier
                        <span class="sr-only">{{ gameKey.game_name }}</span>
                    </SecondaryButton>
                    <DangerButton type="button" @click="openRemove(gameKey)">
                        Retirer
                        <span class="sr-only">{{ gameKey.game_name }}</span>
                    </DangerButton>
                </template>
            </KeyList>

            <Pagination :paginator="keys" />
        </template>

        <ConfirmModal
            :show="editing"
            title="Modifier la clé"
            confirm-label="Enregistrer"
            :danger="false"
            :disabled="editForm.processing"
            @close="editing = false"
            @confirm="update"
        >
            <p class="break-words">{{ selected?.game_name }}</p>

            <LauncherField
                id="cle-launcher"
                v-model="editForm.launcher"
                :launchers="launchers"
                :error="editForm.errors.launcher"
            />

            <FormField
                id="cle-prix"
                v-model="editForm.price"
                label="Prix (EUR)"
                type="number"
                min="0.01"
                step="0.01"
                class="font-gg-mono"
                :error="editForm.errors.price"
            />

            <FormField
                id="cle-promotion"
                v-model="editForm.promotion"
                label="Promotion en % (facultatif)"
                type="number"
                min="1"
                max="100"
                step="1"
                class="font-gg-mono"
                :error="editForm.errors.promotion"
            />
        </ConfirmModal>

        <RemoveKeyModal
            :show="removing"
            :game-key="selected"
            route-name="seller.keys.destroy"
            title="Retirer cette clé de la vente ?"
            confirm-label="Retirer la clé"
            @close="removing = false"
        >
            La clé de {{ selected?.game_name }} ne sera plus proposée à la vente.
        </RemoveKeyModal>
    </AccountLayout>
</template>
