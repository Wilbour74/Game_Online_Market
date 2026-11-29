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
import { formatCurrency, formatDate, formatNumber, formatPeriod } from '@/utils/format';
import { Head, Link } from '@inertiajs/vue3';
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
    balance: {
        type: Object,
        required: true,
    },
});

const blockedHint = computed(() => {
    if (props.balance.next_unlock_at) {
        return `Prochain déblocage le ${formatDate(props.balance.next_unlock_at)}`;
    }

    return props.balance.blocked > 0
        ? 'En attente de la résolution d’un litige'
        : 'Aucun montant bloqué';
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
            <section aria-labelledby="balance-title">
                <h2
                    id="balance-title"
                    class="mb-3 font-gg-display text-lg font-semibold text-gg-ink"
                >
                    Mes gains
                </h2>
                <dl class="grid gap-4 sm:grid-cols-2">
                    <StatTile
                        label="Solde disponible"
                        :value="formatCurrency(balance.available)"
                        :hint="`Ventes de ${balance.guarantee_days} jours ou plus, sans litige`"
                    />
                    <StatTile
                        label="Bloqué (délai de garantie)"
                        :value="formatCurrency(balance.blocked)"
                        :hint="blockedHint"
                    />
                </dl>
                <p class="mt-2 text-xs text-gg-faint">
                    Hors frais de service. Une clé remboursée sort des deux
                    soldes.
                </p>
            </section>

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
