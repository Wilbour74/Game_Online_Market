<script setup>
import { statusLabel } from '@/utils/labels';
import { computed } from 'vue';

const props = defineProps({
    status: {
        type: String,
        required: true,
    },
});

const tone = computed(
    () =>
        ({
            available: 'border-gg-lime text-gg-lime',
            paid: 'border-gg-lime text-gg-lime',
            reserved: 'border-gg-wait text-gg-wait',
            'awaiting payment': 'border-gg-wait text-gg-wait',
            expired: 'border-gg-border text-gg-faint',
            open: 'border-gg-wait text-gg-wait',
            seller_replied: 'border-gg-wait text-gg-wait',
            refunded: 'border-gg-lime text-gg-lime',
            replaced: 'border-gg-lime text-gg-lime',
            rejected: 'border-gg-border text-gg-faint',
        })[props.status] ?? 'border-gg-border text-gg-soft',
);
</script>

<template>
    <span
        class="inline-flex whitespace-nowrap rounded-full border px-2.5 py-0.5 text-xs font-medium"
        :class="tone"
    >
        {{ statusLabel(status) }}
    </span>
</template>
