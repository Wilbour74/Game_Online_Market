<script setup>
import GameThumb from '@/Components/Account/GameThumb.vue';
import Panel from '@/Components/Account/Panel.vue';
import StatusBadge from '@/Components/Account/StatusBadge.vue';
import AccountLayout from '@/Layouts/AccountLayout.vue';
import { formatDateTime } from '@/utils/format';
import { Head, Link } from '@inertiajs/vue3';

defineProps({
    report: {
        type: Object,
        required: true,
    },
});

const ROLE_TONES = {
    buyer: 'border-gg-border bg-gg-raised',
    seller: 'border-gg-lime/40 bg-gg-surface',
    admin: 'border-gg-lime/40 bg-gg-surface',
    system: 'border-gg-border bg-gg-surface',
};
</script>

<template>
    <Head :title="`Signalement : ${report.game_name}`" />

    <AccountLayout :title="`Signalement : ${report.game_name}`">
        <template #actions>
            <Link :href="route('profile.reports.index')" class="gg-btn-secondary self-start">
                Retour à mes signalements
            </Link>
        </template>

        <Panel>
            <div class="flex items-start gap-3">
                <GameThumb :src="report.game_image" />
                <div class="min-w-0 flex-1">
                    <p class="break-words font-medium text-gg-ink">{{ report.game_name }}</p>
                    <p class="text-sm text-gg-faint">
                        À activer sur {{ report.launcher_label }} · Vendu par {{ report.seller_name }}
                    </p>
                </div>
                <StatusBadge :status="report.status" />
            </div>

            <dl class="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <div>
                    <dt class="text-sm text-gg-soft">Motif</dt>
                    <dd class="mt-1 text-sm">{{ report.reason_label }}</dd>
                </div>
                <div>
                    <dt class="text-sm text-gg-soft">Signalé le</dt>
                    <dd class="mt-1 text-sm">{{ formatDateTime(report.created_at) }}</dd>
                </div>
                <div v-if="!report.is_resolved">
                    <dt class="text-sm text-gg-soft">Réponse attendue avant le</dt>
                    <dd class="mt-1 text-sm">{{ formatDateTime(report.respond_before) }}</dd>
                </div>
                <div v-else-if="report.resolved_at">
                    <dt class="text-sm text-gg-soft">Traité le</dt>
                    <dd class="mt-1 text-sm">{{ formatDateTime(report.resolved_at) }}</dd>
                </div>
                <div>
                    <dt class="text-sm text-gg-soft">Commande</dt>
                    <dd class="mt-1 text-sm">
                        <Link
                            :href="report.order_url"
                            class="gg-focus inline-flex min-h-11 items-center rounded-md text-gg-lime underline underline-offset-2"
                        >
                            Commande #{{ report.order_id }}
                        </Link>
                    </dd>
                </div>
            </dl>

            <p
                v-if="!report.is_resolved"
                class="mt-2 rounded-md bg-gg-raised p-3 text-sm text-gg-soft"
            >
                Sans réponse avant cette échéance, tu es remboursé automatiquement.
            </p>
        </Panel>

        <Panel v-if="report.screenshot_url" title="Ta capture">
            <a
                :href="report.screenshot_url"
                target="_blank"
                rel="noopener"
                class="gg-focus inline-block rounded-md"
            >
                <img
                    :src="report.screenshot_url"
                    alt="Capture du message d’erreur jointe à ton signalement"
                    class="max-h-72 max-w-full rounded-md border border-gg-border object-contain"
                />
                <span class="sr-only"> (s’ouvre dans un nouvel onglet)</span>
            </a>
        </Panel>

        <Panel title="Historique" description="Chaque étape du traitement, de la plus ancienne à la plus récente.">
            <ol class="space-y-3">
                <li
                    v-for="entry in report.history"
                    :key="entry.id"
                    class="rounded-md border p-3"
                    :class="ROLE_TONES[entry.role] ?? ROLE_TONES.system"
                >
                    <p class="flex flex-wrap items-baseline justify-between gap-x-3 text-sm">
                        <span class="font-medium text-gg-ink">{{ entry.author }}</span>
                        <time :datetime="entry.created_at" class="text-xs text-gg-faint">
                            {{ formatDateTime(entry.created_at) }}
                        </time>
                    </p>
                    <p class="mt-1 whitespace-pre-line break-words text-sm text-gg-soft">
                        {{ entry.body }}
                    </p>
                </li>
            </ol>
        </Panel>
    </AccountLayout>
</template>
