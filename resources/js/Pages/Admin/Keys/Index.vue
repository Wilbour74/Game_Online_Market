<script setup>
import EmptyState from '@/Components/Account/EmptyState.vue';
import KeyList from '@/Components/Account/KeyList.vue';
import Pagination from '@/Components/Account/Pagination.vue';
import RemoveKeyModal from '@/Components/Account/RemoveKeyModal.vue';
import SearchFilter from '@/Components/Account/SearchFilter.vue';
import DangerButton from '@/Components/DangerButton.vue';
import AccountLayout from '@/Layouts/AccountLayout.vue';
import { Head } from '@inertiajs/vue3';
import { ref } from 'vue';

defineProps({
    keys: {
        type: Object,
        required: true,
    },
    filters: {
        type: Object,
        required: true,
    },
});

const selected = ref(null);
const removing = ref(false);

const openRemove = (key) => {
    selected.value = key;
    removing.value = true;
};
</script>

<template>
    <Head title="Offres" />

    <AccountLayout title="Offres">
        <SearchFilter
            route-name="admin.keys.index"
            label="Rechercher une offre"
            :search="filters.search"
        />

        <EmptyState
            v-if="keys.data.length === 0"
            title="Aucune offre"
            :description="
                filters.search ? 'Aucune offre ne correspond à la recherche.' : null
            "
        />

        <template v-else>
            <KeyList :keys="keys.data" label="Liste des offres" with-seller>
                <template #actions="{ gameKey }">
                    <DangerButton type="button" @click="openRemove(gameKey)">
                        Retirer
                        <span class="sr-only">{{ gameKey.game_name }}</span>
                    </DangerButton>
                </template>
            </KeyList>

            <Pagination :paginator="keys" />
        </template>

        <RemoveKeyModal
            :show="removing"
            :game-key="selected"
            route-name="admin.keys.destroy"
            title="Retirer cette offre de la vente ?"
            confirm-label="Retirer l'offre"
            @close="removing = false"
        >
            L'offre de {{ selected?.game_name }}, vendue par
            {{ selected?.seller_name }}, ne sera plus proposée.
        </RemoveKeyModal>
    </AccountLayout>
</template>
