<script setup>
import EmptyState from '@/Components/Account/EmptyState.vue';
import Pagination from '@/Components/Account/Pagination.vue';
import StatusBadge from '@/Components/Account/StatusBadge.vue';
import StatusFilter from '@/Components/Account/StatusFilter.vue';
import TableScroll from '@/Components/Account/TableScroll.vue';
import AccountLayout from '@/Layouts/AccountLayout.vue';
import { formatCurrency, formatDate } from '@/utils/format';
import { ORDER_STATUS_OPTIONS } from '@/utils/labels';
import { Head, Link } from '@inertiajs/vue3';

const props = defineProps({
    orders: {
        type: Object,
        required: true,
    },
    filters: {
        type: Object,
        required: true,
    },
});

// Transmis au detail pour que « Retour aux commandes » retrouve cette liste.
const showUrl = (order) =>
    route('profile.orders.show', {
        order: order.id,
        ...(props.filters.status ? { status: props.filters.status } : {}),
        ...(props.orders.current_page > 1
            ? { page: props.orders.current_page }
            : {}),
    });
</script>

<template>
    <Head title="Mes commandes" />

    <AccountLayout title="Mes commandes">
        <StatusFilter
            route-name="profile.orders.index"
            :options="ORDER_STATUS_OPTIONS"
            :status="filters.status"
        />

        <EmptyState
            v-if="orders.data.length === 0"
            title="Aucune commande"
            :description="
                filters.status
                    ? 'Aucune commande ne correspond à ce statut.'
                    : 'Vos commandes apparaîtront ici.'
            "
        />

        <template v-else>
            <TableScroll label="Liste de mes commandes">
                <thead>
                    <tr>
                        <th scope="col">Numéro</th>
                        <th scope="col">Date</th>
                        <th scope="col" class="text-right">Articles</th>
                        <th scope="col" class="text-right">Total</th>
                        <th scope="col">Statut</th>
                        <th scope="col"><span class="sr-only">Détail</span></th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="order in orders.data" :key="order.id">
                        <td class="font-gg-mono">#{{ order.id }}</td>
                        <td class="whitespace-nowrap">
                            {{ formatDate(order.created_at) }}
                        </td>
                        <td class="text-right font-gg-mono">
                            {{ order.items_count }}
                        </td>
                        <td class="whitespace-nowrap text-right font-gg-mono">
                            {{ formatCurrency(order.total_price) }}
                        </td>
                        <td><StatusBadge :status="order.status" /></td>
                        <td class="text-right">
                            <Link
                                :href="showUrl(order)"
                                class="gg-focus inline-flex min-h-11 items-center rounded-md px-3 text-gg-lime underline underline-offset-2"
                            >
                                Voir
                                <span class="sr-only">
                                    la commande {{ order.id }}
                                </span>
                            </Link>
                        </td>
                    </tr>
                </tbody>
            </TableScroll>

            <Pagination :paginator="orders" />
        </template>
    </AccountLayout>
</template>
