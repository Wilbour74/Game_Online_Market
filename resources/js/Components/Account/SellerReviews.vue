<script setup>
import Panel from '@/Components/Account/Panel.vue';
import StarRating from '@/Components/Account/StarRating.vue';
import { formatDate, formatNumber, formatRating, formatSales } from '@/utils/format';

defineProps({
    reputation: {
        type: Object,
        required: true,
    },
});
</script>

<template>
    <Panel
        title="Avis des acheteurs"
        description="Ce que les acheteurs voient sur tes offres."
    >
        <div class="flex flex-wrap items-baseline gap-x-4 gap-y-1">
            <template v-if="reputation.ratings_count > 0">
                <p class="font-gg-mono text-2xl font-medium text-gg-ink">
                    {{ formatRating(reputation.average) }}
                    <span class="text-sm text-gg-faint">sur 5</span>
                </p>
                <StarRating :value="reputation.average" class="text-xl" />
                <p class="text-sm text-gg-soft">
                    {{ formatNumber(reputation.ratings_count) }}
                    {{ reputation.ratings_count > 1 ? 'notes' : 'note' }}
                    · {{ formatSales(reputation.sales_count) }}
                </p>
            </template>
            <p v-else class="text-sm text-gg-soft">
                Aucune note pour le moment · {{ formatSales(reputation.sales_count) }}
            </p>
        </div>

        <p
            v-if="reputation.is_new"
            class="mt-2 text-sm text-gg-faint"
            data-test="new-seller-hint"
        >
            Les acheteurs te voient comme « Nouveau vendeur » jusqu’à
            {{ reputation.min_ratings }} notes.
        </p>

        <ul
            v-if="reputation.comments.length > 0"
            class="mt-4 divide-y divide-gg-border"
            aria-label="Derniers commentaires"
        >
            <li
                v-for="comment in reputation.comments"
                :key="comment.id"
                class="py-3 first:pt-0 last:pb-0"
            >
                <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                    <StarRating :value="comment.rating" />
                    <p class="text-sm text-gg-soft">
                        {{ comment.buyer }} · {{ formatDate(comment.created_at) }}
                    </p>
                </div>
                <p class="mt-1 whitespace-pre-line break-words text-sm text-gg-ink">
                    {{ comment.comment }}
                </p>
            </li>
        </ul>
        <p
            v-else-if="reputation.ratings_count > 0"
            class="mt-4 text-sm text-gg-faint"
        >
            Aucun commentaire pour le moment.
        </p>
    </Panel>
</template>
