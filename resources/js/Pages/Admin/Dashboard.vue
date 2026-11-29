<script setup>
import EmptyState from '@/Components/Account/EmptyState.vue';
import Panel from '@/Components/Account/Panel.vue';
import PeriodSelector from '@/Components/Account/PeriodSelector.vue';
import StatTile from '@/Components/Account/StatTile.vue';
import TopTable from '@/Components/Account/TopTable.vue';
import PieChart from '@/Components/Charts/PieChart.vue';
import RevenueBarChart from '@/Components/Charts/RevenueBarChart.vue';
import { genreSlices, statusSlices } from '@/Components/Charts/theme';
import AccountLayout from '@/Layouts/AccountLayout.vue';
import { formatCurrency, formatNumber, formatPeriod } from '@/utils/format';
import { Head } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

const props = defineProps({
    period: {
        type: [Number, String],
        required: true,
    },
    has_sales: {
        type: Boolean,
        required: true,
    },
    summary: {
        type: Object,
        required: true,
    },
    sales_series: {
        type: Array,
        required: true,
    },
    orders_by_status: {
        type: Array,
        required: true,
    },
    sales_by_genre: {
        type: Array,
        required: true,
    },
    top_sellers: {
        type: Array,
        required: true,
    },
    top_games: {
        type: Array,
        required: true,
    },
});

const loading = ref(false);

// Des commandes en attente existent sans la moindre vente payée.
const hasOrders = computed(() =>
    props.orders_by_status.some(({ count }) => Number(count) > 0),
);
</script>

<template>
    <Head title="Administration" />

    <AccountLayout title="Tableau de bord">
        <template #actions>
            <PeriodSelector
                route-name="admin.dashboard"
                :period="period"
                :summary="`${formatPeriod(period)} : volume de ventes ${formatCurrency(summary.sales_volume)}, ${formatNumber(summary.orders_count)} commandes.`"
                @loading="loading = $event"
            />
        </template>

        <div
            class="space-y-6 transition-opacity"
            :class="{ 'opacity-60': loading }"
        >
            <dl class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                <StatTile
                    label="Volume de ventes"
                    :value="formatCurrency(summary.sales_volume)"
                    :hint="formatPeriod(period)"
                />
                <StatTile
                    label="Frais de service encaissés"
                    :value="formatCurrency(summary.service_fees)"
                    :hint="`${formatPeriod(period)} · hors volume de ventes`"
                />
                <StatTile
                    label="Commandes"
                    :value="formatNumber(summary.orders_count)"
                    :hint="formatPeriod(period)"
                />
                <StatTile
                    label="Utilisateurs"
                    :value="formatNumber(summary.users_count)"
                    hint="Au total"
                />
                <StatTile
                    label="Vendeurs"
                    :value="formatNumber(summary.sellers_count)"
                    hint="Au total"
                />
                <StatTile
                    label="Clés disponibles"
                    :value="formatNumber(summary.keys_available)"
                    hint="En ce moment"
                />
                <StatTile
                    label="Clés vendues"
                    :value="formatNumber(summary.keys_sold)"
                    hint="En ce moment"
                />
            </dl>

            <EmptyState
                v-if="!has_sales"
                title="Aucune vente sur cette période"
                description="Les graphiques de ventes apparaîtront dès la première vente payée."
            />

            <Panel
                v-else
                title="Volume de ventes par jour"
                :description="formatPeriod(period)"
            >
                <RevenueBarChart
                    :series="sales_series"
                    :label="`Volume de ventes sur ${period} jours`"
                />
            </Panel>

            <div v-if="hasOrders || has_sales" class="grid gap-6 xl:grid-cols-2">
                <Panel
                    v-if="hasOrders"
                    title="Commandes par statut"
                    :description="formatPeriod(period)"
                >
                    <PieChart
                        :slices="statusSlices(orders_by_status)"
                        label="Répartition des commandes par statut"
                    />
                </Panel>

                <template v-if="has_sales">
                    <Panel
                        title="Ventes par genre"
                        :description="formatPeriod(period)"
                    >
                        <PieChart
                            :slices="genreSlices(sales_by_genre)"
                            :format="formatCurrency"
                            label="Répartition des ventes par genre"
                        />
                    </Panel>

                    <Panel
                        title="Top 5 des vendeurs"
                        :description="formatPeriod(period)"
                    >
                        <TopTable
                            :rows="top_sellers"
                            name-heading="Vendeur"
                            label="Vendeurs ayant le plus vendu"
                        />
                    </Panel>

                    <Panel
                        title="Top 5 des jeux"
                        :description="formatPeriod(period)"
                    >
                        <TopTable
                            :rows="top_games"
                            name-heading="Jeu"
                            label="Jeux les plus vendus"
                        />
                    </Panel>
                </template>
            </div>
        </div>
    </AccountLayout>
</template>
