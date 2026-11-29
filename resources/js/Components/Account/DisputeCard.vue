<script setup>
import GameThumb from '@/Components/Account/GameThumb.vue';
import StatusBadge from '@/Components/Account/StatusBadge.vue';
import { formatCurrency, formatDateTime, formatRemaining } from '@/utils/format';
import { computed, onBeforeUnmount, onMounted, ref, useId } from 'vue';

const props = defineProps({
    dispute: {
        type: Object,
        required: true,
    },
    // « seller » ou « admin » : le vendeur n'a pas à voir l'identifiant Stripe.
    viewer: {
        type: String,
        default: 'seller',
    },
});

const titleId = useId();

// Le temps restant se met à jour sans recharger la page.
const now = ref(Date.now());
let timer = null;

onMounted(() => {
    timer = setInterval(() => {
        now.value = Date.now();
    }, 30000);
});

onBeforeUnmount(() => clearInterval(timer));

const remaining = computed(() => formatRemaining(props.dispute.respond_before, now.value));

const overdue = computed(() => new Date(props.dispute.respond_before).getTime() <= now.value);

const ROLE_TONES = {
    buyer: 'border-gg-border bg-gg-raised',
    seller: 'border-gg-lime/40 bg-gg-surface',
    admin: 'border-gg-lime/40 bg-gg-surface',
    system: 'border-gg-border bg-gg-surface',
};
</script>

<template>
    <article
        :aria-labelledby="titleId"
        class="min-w-0 rounded-lg border border-gg-border bg-gg-surface p-4 sm:p-6"
    >
        <div class="flex items-start gap-3">
            <GameThumb :src="dispute.game_image" />
            <div class="min-w-0 flex-1">
                <h2 :id="titleId" class="break-words font-medium text-gg-ink">
                    {{ dispute.game_name }}
                </h2>
                <p class="text-sm text-gg-faint">
                    {{ dispute.launcher_label }} · Vendu par {{ dispute.seller_name }} ·
                    Commande #{{ dispute.order_id }}
                </p>
            </div>
            <StatusBadge :status="dispute.status" />
        </div>

        <dl class="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <div>
                <dt class="text-sm text-gg-soft">Motif</dt>
                <dd class="mt-1 text-sm">{{ dispute.reason_label }}</dd>
            </div>
            <div>
                <dt class="text-sm text-gg-soft">Signalé le</dt>
                <dd class="mt-1 text-sm">{{ formatDateTime(dispute.created_at) }}</dd>
            </div>
            <div v-if="!dispute.is_resolved">
                <dt class="text-sm text-gg-soft">Échéance des 72 h</dt>
                <dd class="mt-1 text-sm">
                    <span :class="overdue ? 'font-medium text-gg-danger' : 'font-medium text-gg-wait'">
                        {{ remaining }}
                    </span>
                    <span class="block text-xs text-gg-faint">
                        {{ formatDateTime(dispute.respond_before) }}
                    </span>
                </dd>
            </div>
            <div v-else>
                <dt class="text-sm text-gg-soft">Traité le</dt>
                <dd class="mt-1 text-sm">{{ formatDateTime(dispute.resolved_at) }}</dd>
            </div>
            <div>
                <dt class="text-sm text-gg-soft">{{ dispute.status === 'refunded' ? 'Montant remboursé' : 'Montant remboursable' }}</dt>
                <dd class="mt-1 font-gg-mono text-sm">{{ formatCurrency(dispute.refund_amount) }}</dd>
            </div>
        </dl>

        <div class="mt-4">
            <p class="text-sm text-gg-soft">Description de l’acheteur</p>
            <p class="mt-1 whitespace-pre-line break-words text-sm text-gg-ink">
                {{ dispute.description }}
            </p>
        </div>

        <div v-if="dispute.screenshot_url" class="mt-4">
            <a
                :href="dispute.screenshot_url"
                target="_blank"
                rel="noopener"
                class="gg-focus inline-block rounded-md"
            >
                <img
                    :src="dispute.screenshot_url"
                    alt="Capture du message d’erreur jointe au signalement"
                    class="max-h-48 max-w-full rounded-md border border-gg-border object-contain"
                />
                <span class="sr-only"> (s’ouvre dans un nouvel onglet)</span>
            </a>
        </div>

        <p
            v-if="viewer === 'admin' && dispute.stripe_refund_id"
            class="mt-4 text-xs text-gg-faint"
        >
            Remboursement Stripe :
            <span class="font-gg-mono">{{ dispute.stripe_refund_id }}</span>
        </p>

        <details class="mt-4 rounded-md border border-gg-border">
            <summary
                class="gg-focus flex min-h-11 cursor-pointer items-center rounded-md px-3 text-sm text-gg-soft hover:text-gg-ink"
            >
                Historique ({{ dispute.history.length }})
            </summary>
            <ol class="space-y-3 p-3">
                <li
                    v-for="entry in dispute.history"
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
        </details>

        <div v-if="$slots.actions" class="mt-4 flex flex-col gap-3 sm:flex-row sm:flex-wrap">
            <slot name="actions" />
        </div>
    </article>
</template>
