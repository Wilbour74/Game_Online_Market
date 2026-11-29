<script setup>
import ActivationGuideButton from '@/Components/Account/ActivationGuideButton.vue';
import CopyButton from '@/Components/Account/CopyButton.vue';
import GameThumb from '@/Components/Account/GameThumb.vue';
import Panel from '@/Components/Account/Panel.vue';
import SellerRatingForm from '@/Components/Account/SellerRatingForm.vue';
import StatusBadge from '@/Components/Account/StatusBadge.vue';
import AccountLayout from '@/Layouts/AccountLayout.vue';
import { formatCurrency, formatDate, formatDateTime } from '@/utils/format';
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

defineProps({
    order: {
        type: Object,
        required: true,
    },
});

const page = usePage();

const backUrl = computed(() => {
    const query = new URLSearchParams(page.url.split('?')[1] ?? '');

    return route('profile.orders.index', {
        ...(query.get('status') ? { status: query.get('status') } : {}),
        ...(query.get('page') ? { page: query.get('page') } : {}),
    });
});
</script>

<template>
    <Head :title="`Commande ${order.id}`" />

    <AccountLayout :title="`Commande #${order.id}`">
        <template #actions>
            <Link
                :href="backUrl"
                class="gg-btn-secondary self-start"
            >
                Retour aux commandes
            </Link>
        </template>

        <Panel>
            <dl class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <div>
                    <dt class="text-sm text-gg-soft">Statut</dt>
                    <dd class="mt-1"><StatusBadge :status="order.status" /></dd>
                </div>
                <div>
                    <dt class="text-sm text-gg-soft">Passée le</dt>
                    <dd class="mt-1 text-sm">
                        {{ formatDateTime(order.created_at) }}
                    </dd>
                </div>
                <div>
                    <dt class="text-sm text-gg-soft">Payée le</dt>
                    <dd class="mt-1 text-sm">
                        {{ formatDateTime(order.paid_at) }}
                    </dd>
                </div>
                <div v-if="order.expires_at">
                    <dt class="text-sm text-gg-soft">Réservation</dt>
                    <dd class="mt-1 text-sm">
                        {{ order.status === 'expired' ? 'Expirée le' : 'Expire le' }}
                        {{ formatDateTime(order.expires_at) }}
                    </dd>
                </div>
                <div v-if="order.service_fee > 0">
                    <dt class="text-sm text-gg-soft">Dont frais de service</dt>
                    <dd class="mt-1 font-gg-mono text-sm">
                        {{ formatCurrency(order.service_fee) }}
                    </dd>
                </div>
                <div>
                    <dt class="text-sm text-gg-soft">Total</dt>
                    <dd class="mt-1 font-gg-mono text-lg">
                        {{ formatCurrency(order.total_price) }}
                    </dd>
                </div>
                <div v-if="order.refunded_total > 0">
                    <dt class="text-sm text-gg-soft">Remboursé</dt>
                    <dd class="mt-1 font-gg-mono text-sm">
                        {{ formatCurrency(order.refunded_total) }}
                    </dd>
                </div>
            </dl>
        </Panel>

        <Panel v-if="order.withdrawal_waived_at">
            <p class="text-sm text-gg-soft">
                Renonciation à la rétractation acceptée le
                {{ formatDateTime(order.withdrawal_waived_at) }}
            </p>
        </Panel>

        <Panel v-if="order.guarantee.ends_at">
            <p class="text-sm text-gg-soft">
                <template v-if="order.guarantee.active">
                    Garantie ggdeals : tu peux signaler une clé qui ne marche pas jusqu’au
                    {{ formatDate(order.guarantee.ends_at) }}.
                </template>
                <template v-else>
                    Le délai de garantie de {{ order.guarantee.days }} jours s’est terminé le
                    {{ formatDate(order.guarantee.ends_at) }} : les clés ne peuvent plus être signalées.
                </template>
                <Link :href="route('warranty')" class="gg-link ml-1">Ce qui est couvert</Link>
            </p>
        </Panel>

        <Panel title="Articles">
            <ul class="divide-y divide-gg-border">
                <li
                    v-for="line in order.lines"
                    :key="line.id"
                    class="space-y-3 py-4 first:pt-0 last:pb-0"
                >
                    <div class="flex items-start gap-3">
                        <GameThumb :src="line.game_image" />

                        <div class="min-w-0 flex-1">
                            <p class="break-words font-medium text-gg-ink">
                                {{ line.game_name }}
                            </p>
                            <p class="text-sm text-gg-faint">
                                <span class="text-gg-ink">À activer sur {{ line.launcher_label }}</span>
                                · Vendu par {{ line.seller_name }}
                            </p>
                        </div>

                        <p class="whitespace-nowrap font-gg-mono text-gg-ink">
                            {{ formatCurrency(line.unit_price) }}
                        </p>
                    </div>

                    <div
                        v-if="line.code"
                        class="flex flex-col gap-3 rounded-md bg-gg-raised p-3 sm:flex-row sm:items-center sm:justify-between"
                    >
                        <code
                            class="min-w-0 break-all font-gg-mono text-sm text-gg-ink"
                        >
                            {{ line.code }}
                        </code>
                        <CopyButton
                            :value="line.code"
                            :label="`Copier la clé de ${line.game_name}`"
                            class="shrink-0"
                        />
                    </div>
                    <p v-else-if="line.refunded_amount !== null" class="text-sm text-gg-soft">
                        Clé remboursée : {{ formatCurrency(line.refunded_amount) }}
                    </p>
                    <p v-else class="text-sm text-gg-soft">
                        Clé disponible après paiement
                    </p>

                    <div v-if="line.code" class="flex flex-wrap items-center gap-3">
                        <ActivationGuideButton
                            :launcher="line.launcher"
                            :launcher-label="line.launcher_label"
                            :code="line.code"
                            :game-name="line.game_name"
                        />
                        <Link
                            v-if="line.can_report"
                            :href="line.report_url"
                            class="gg-btn-secondary"
                        >
                            Signaler un problème
                            <span class="sr-only">avec {{ line.game_name }}</span>
                        </Link>
                    </div>

                    <p
                        v-if="line.report"
                        class="flex flex-wrap items-center gap-x-3 gap-y-1 text-sm text-gg-soft"
                    >
                        <span>Signalement</span>
                        <StatusBadge :status="line.report.status" />
                        <Link :href="line.report.url" class="gg-link">
                            Suivre le signalement
                            <span class="sr-only">de {{ line.game_name }}</span>
                        </Link>
                    </p>
                </li>
            </ul>
        </Panel>

        <Panel
            v-if="order.seller_ratings.length > 0"
            title="Noter les vendeurs"
            description="Ta note aide les autres acheteurs à choisir. Elle s’ouvre 2 jours après le paiement et reste modifiable 30 jours."
        >
            <div class="divide-y divide-gg-border">
                <SellerRatingForm
                    v-for="seller in order.seller_ratings"
                    :key="seller.seller_id"
                    :seller="seller"
                />
            </div>
        </Panel>
    </AccountLayout>
</template>
