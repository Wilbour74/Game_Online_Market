<script setup>
import EmptyState from '@/Components/Account/EmptyState.vue';
import Pagination from '@/Components/Account/Pagination.vue';
import StatusBadge from '@/Components/Account/StatusBadge.vue';
import StatusFilter from '@/Components/Account/StatusFilter.vue';
import TableScroll from '@/Components/Account/TableScroll.vue';
import AccountLayout from '@/Layouts/AccountLayout.vue';
import { formatCurrency, formatDate } from '@/utils/format';
import { ORDER_STATUS_OPTIONS } from '@/utils/labels';
import { Head } from '@inertiajs/vue3';

defineProps({
    orders: {
        type: Object,
        required: true,
    },
    filters: {
        type: Object,
        required: true,
    },
});
</script>

<template>
    <Head title="Commandes" />

    <AccountLayout title="Toutes les commandes">
        <StatusFilter
            route-name="admin.orders.index"
            :options="ORDER_STATUS_OPTIONS"
            :status="filters.status"
        />

        <EmptyState
            v-if="orders.data.length === 0"
            title="Aucune commande"
            :description="
                filters.status
                    ? 'Aucune commande ne correspond à ce statut.'
                    : null
            "
        />

        <template v-else>
            <TableScroll label="Liste des commandes" min-width="46rem">
                <thead>
                    <tr>
                        <th scope="col">Numéro</th>
                        <th scope="col">Acheteur</th>
                        <th scope="col">Passée le</th>
                        <th scope="col">Payée le</th>
                        <th scope="col" class="text-right">Articles</th>
                        <th scope="col" class="text-right">Total</th>
                        <th scope="col">Statut</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="order in orders.data" :key="order.id">
                        <td class="font-gg-mono">#{{ order.id }}</td>
                        <td class="break-words">{{ order.buyer_name }}</td>
                        <td class="whitespace-nowrap">
                            {{ formatDate(order.created_at) }}
                        </td>
                        <td class="whitespace-nowrap">
                            {{ formatDate(order.paid_at) }}
                        </td>
                        <td class="text-right font-gg-mono">
                            {{ order.items_count }}
                        </td>
                        <td class="whitespace-nowrap text-right font-gg-mono">
                            {{ formatCurrency(order.total_price) }}
                        </td>
                        <td><StatusBadge :status="order.status" /></td>
                    </tr>
                </tbody>
            </TableScroll>

            <Pagination :paginator="orders" />
        </template>
    </AccountLayout>
</template>
