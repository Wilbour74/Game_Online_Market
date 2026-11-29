<script setup>
import EmptyState from '@/Components/Account/EmptyState.vue';
import GameThumb from '@/Components/Account/GameThumb.vue';
import Pagination from '@/Components/Account/Pagination.vue';
import StatusBadge from '@/Components/Account/StatusBadge.vue';
import TableScroll from '@/Components/Account/TableScroll.vue';
import AccountLayout from '@/Layouts/AccountLayout.vue';
import { formatDate, formatDateTime } from '@/utils/format';
import { Head, Link } from '@inertiajs/vue3';

defineProps({
    reports: {
        type: Object,
        required: true,
    },
});
</script>

<template>
    <Head title="Mes signalements" />

    <AccountLayout
        title="Mes signalements"
        description="Les clés que tu as signalées, avec la réponse du vendeur."
    >
        <EmptyState
            v-if="reports.data.length === 0"
            title="Aucun signalement"
            description="Si une clé ne marche pas, signale-la depuis ta commande, dans le délai de garantie."
        >
            <Link :href="route('profile.orders.index')" class="gg-btn-secondary">
                Voir mes commandes
            </Link>
            <Link :href="route('warranty')" class="gg-link ml-2">
                Garantie ggdeals
            </Link>
        </EmptyState>

        <template v-else>
            <TableScroll label="Liste de mes signalements">
                <thead>
                    <tr>
                        <th scope="col">Jeu</th>
                        <th scope="col">Motif</th>
                        <th scope="col">Vendeur</th>
                        <th scope="col">Signalé le</th>
                        <th scope="col">Statut</th>
                        <th scope="col"><span class="sr-only">Suivi</span></th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="report in reports.data" :key="report.id">
                        <td>
                            <div class="flex min-w-[10rem] items-center gap-3">
                                <GameThumb :src="report.game_image" />
                                <span class="break-words">{{ report.game_name }}</span>
                            </div>
                        </td>
                        <td>{{ report.reason_label }}</td>
                        <td>{{ report.seller_name }}</td>
                        <td class="whitespace-nowrap">
                            {{ formatDate(report.created_at) }}
                        </td>
                        <td>
                            <StatusBadge :status="report.status" />
                            <p v-if="report.respond_before" class="mt-1 text-xs text-gg-faint">
                                Réponse attendue avant le
                                {{ formatDateTime(report.respond_before) }}
                            </p>
                        </td>
                        <td class="text-right">
                            <Link
                                :href="report.url"
                                class="gg-focus inline-flex min-h-11 items-center rounded-md px-3 text-gg-lime underline underline-offset-2"
                            >
                                Suivre
                                <span class="sr-only">
                                    le signalement de {{ report.game_name }}
                                </span>
                            </Link>
                        </td>
                    </tr>
                </tbody>
            </TableScroll>

            <Pagination :paginator="reports" />
        </template>
    </AccountLayout>
</template>
