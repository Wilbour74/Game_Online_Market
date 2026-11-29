<script setup>
import EmptyState from '@/Components/Account/EmptyState.vue';
import Panel from '@/Components/Account/Panel.vue';
import PeriodSelector from '@/Components/Account/PeriodSelector.vue';
import SellerReviews from '@/Components/Account/SellerReviews.vue';
import StatTile from '@/Components/Account/StatTile.vue';
import TopTable from '@/Components/Account/TopTable.vue';
import PieChart from '@/Components/Charts/PieChart.vue';
import RevenueBarChart from '@/Components/Charts/RevenueBarChart.vue';
import { statusSlices } from '@/Components/Charts/theme';
import AccountLayout from '@/Layouts/AccountLayout.vue';
import { formatCurrency, formatNumber, formatPeriod } from '@/utils/format';
import { Head, Link } from '@inertiajs/vue3';
import { ref } from 'vue';

defineProps({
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
    revenue_series: {
        type: Array,
        required: true,
    },
    keys_by_status: {
        type: Array,
        required: true,
    },
    top_games: {
        type: Array,
        required: true,
    },
    reputation: {
        type: Object,
        required: true,
    },
});

const loading = ref(false);
</script>

<template>
    <Head title="Statistiques" />

    <AccountLayout title="Statistiques">
        <template #actions>
            <PeriodSelector
                route-name="seller.stats"
                :period="period"
                :summary="`${formatPeriod(period)} : revenus ${formatCurrency(summary.revenue)}, ${formatNumber(summary.keys_sold)} clés vendues.`"
                @loading="loading = $event"
            />
        </template>

        <div
            class="space-y-6 transition-opacity"
            :class="{ 'opacity-60': loading }"
        >
            <dl
                class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4"
            >
                <StatTile
                    label="Revenus"
                    :value="formatCurrency(summary.revenue)"
                    :hint="formatPeriod(period)"
                />
                <StatTile
                    label="Clés vendues"
                    :value="formatNumber(summary.keys_sold)"
                    :hint="formatPeriod(period)"
                />
                <StatTile
                    label="Clés disponibles"
                    :value="formatNumber(summary.keys_available)"
                    hint="En ce moment"
                />
                <StatTile
                    label="Panier moyen"
                    :value="formatCurrency(summary.average_basket)"
                    :hint="formatPeriod(period)"
                />
            </dl>

            <SellerReviews :reputation="reputation" />

            <EmptyState
                v-if="!has_sales"
                title="Aucune vente sur cette période"
                description="Vos graphiques apparaîtront dès votre première vente payée."
            >
                <Link
                    :href="route('seller.keys.index')"
                    class="gg-btn-secondary"
                >
                    Gérer mes clés
                </Link>
            </EmptyState>

            <template v-else>
                <Panel title="Revenus par jour" :description="formatPeriod(period)">
                    <RevenueBarChart
                        :series="revenue_series"
                        :label="`Revenus sur ${period} jours`"
                    />
                </Panel>

                <div class="grid gap-6 xl:grid-cols-2">
                    <Panel title="Clés par statut" description="En ce moment">
                        <PieChart
                            :slices="statusSlices(keys_by_status)"
                            label="Répartition des clés par statut"
                            empty-text="Aucune clé en ce moment."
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
                </div>
            </template>
        </div>
    </AccountLayout>
</template>
