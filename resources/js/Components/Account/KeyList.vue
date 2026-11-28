<script setup>
import GameThumb from '@/Components/Account/GameThumb.vue';
import PromotionValue from '@/Components/Account/PromotionValue.vue';
import StatusBadge from '@/Components/Account/StatusBadge.vue';
import TableScroll from '@/Components/Account/TableScroll.vue';
import { formatCurrency, formatDate, formatRank } from '@/utils/format';

defineProps({
    // Clés de la page courante, chacune avec `can_change` et `launcher_label`.
    keys: {
        type: Array,
        required: true,
    },
    label: {
        type: String,
        required: true,
    },
    withImage: {
        type: Boolean,
        default: false,
    },
    withSeller: {
        type: Boolean,
        default: false,
    },
    // Colonne « Position » : rang du prix payé, `position` et `offers_count`.
    withPosition: {
        type: Boolean,
        default: false,
    },
});
</script>

<template>
    <!-- Cartes tant que le tableau n'a pas la place de s'afficher en entier. -->
    <ul :aria-label="label" class="grid gap-3 md:grid-cols-2 xl:hidden">
        <li
            v-for="key in keys"
            :key="key.id"
            class="flex flex-col gap-3 rounded-lg border border-gg-border bg-gg-surface p-4"
        >
            <div class="flex items-center gap-3">
                <GameThumb v-if="withImage" :src="key.game_image" />
                <p class="min-w-0 break-words font-medium text-gg-ink">
                    {{ key.game_name }}
                </p>
            </div>

            <dl class="grid grid-cols-2 gap-x-4 gap-y-2 text-sm">
                <div class="col-span-2">
                    <dt class="text-gg-faint">Launcher</dt>
                    <dd class="text-gg-ink">{{ key.launcher_label }}</dd>
                </div>
                <div>
                    <dt class="text-gg-faint">Prix</dt>
                    <dd class="font-gg-mono text-gg-ink">
                        {{ formatCurrency(key.price) }}
                    </dd>
                </div>
                <div>
                    <dt class="text-gg-faint">Promotion</dt>
                    <dd><PromotionValue :promotion="key.promotion" /></dd>
                </div>
                <div v-if="withPosition">
                    <dt class="text-gg-faint">Position</dt>
                    <dd class="font-gg-mono text-gg-ink">
                        <template v-if="key.position">
                            {{ formatRank(key.position) }} / {{ key.offers_count }}
                        </template>
                        <template v-else>—</template>
                    </dd>
                </div>
                <div>
                    <dt class="text-gg-faint">Statut</dt>
                    <dd class="mt-0.5"><StatusBadge :status="key.status" /></dd>
                </div>
                <div>
                    <dt class="text-gg-faint">Mise en vente</dt>
                    <dd class="text-gg-ink">
                        {{ formatDate(key.created_at) }}
                    </dd>
                </div>
                <div v-if="withSeller" class="col-span-2">
                    <dt class="text-gg-faint">Vendeur</dt>
                    <dd class="break-words text-gg-ink">
                        {{ key.seller_name }}
                    </dd>
                </div>
            </dl>

            <div v-if="key.can_change" class="mt-auto flex flex-wrap gap-2">
                <slot name="actions" :game-key="key" />
            </div>
        </li>
    </ul>

    <TableScroll :label="label" min-width="56rem" class="hidden xl:block">
        <thead>
            <tr>
                <th scope="col">Jeu</th>
                <th v-if="withSeller" scope="col">Vendeur</th>
                <th scope="col">Launcher</th>
                <th scope="col" class="text-right">Prix</th>
                <th scope="col" class="text-right">Promotion</th>
                <th v-if="withPosition" scope="col" class="!px-2 text-right">
                    Position
                </th>
                <th scope="col">Statut</th>
                <th scope="col">Mise en vente</th>
                <th scope="col"><span class="sr-only">Actions</span></th>
            </tr>
        </thead>
        <tbody>
            <tr v-for="key in keys" :key="key.id">
                <td>
                    <div class="flex items-center gap-3">
                        <GameThumb v-if="withImage" :src="key.game_image" />
                        <span class="min-w-0 break-words">
                            {{ key.game_name }}
                        </span>
                    </div>
                </td>
                <td v-if="withSeller" class="break-words">
                    {{ key.seller_name }}
                </td>
                <td class="whitespace-nowrap">{{ key.launcher_label }}</td>
                <td class="whitespace-nowrap text-right font-gg-mono">
                    {{ formatCurrency(key.price) }}
                </td>
                <td class="text-right">
                    <PromotionValue :promotion="key.promotion" />
                </td>
                <td
                    v-if="withPosition"
                    class="whitespace-nowrap !px-2 text-right tabular-nums"
                >
                    <template v-if="key.position">
                        {{ formatRank(key.position) }} / {{ key.offers_count }}
                    </template>
                    <template v-else>—</template>
                </td>
                <td><StatusBadge :status="key.status" /></td>
                <td class="whitespace-nowrap">
                    {{ formatDate(key.created_at) }}
                </td>
                <td>
                    <div v-if="key.can_change" class="flex justify-end gap-2">
                        <slot name="actions" :game-key="key" />
                    </div>
                </td>
            </tr>
        </tbody>
    </TableScroll>
</template>
