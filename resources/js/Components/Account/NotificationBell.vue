<script setup>
import { formatCurrency, formatDateTime } from '@/utils/format';
import { Link, router, usePage } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';

const page = usePage();

const feed = computed(() => page.props.sellerNotifications);
const unread = computed(() => feed.value?.unread ?? 0);

const open = ref(false);
const root = ref(null);
const trigger = ref(null);

const label = computed(() =>
    unread.value === 0
        ? 'Notifications, aucune non lue'
        : `Notifications, ${unread.value} non lue${unread.value > 1 ? 's' : ''}`,
);

const summary = (item) => {
    const games = item.lines
        .map((line) => (line.launcher ? `${line.game} (${line.launcher})` : line.game))
        .join(', ') + (item.more > 0 ? ` +${item.more} autres` : '');

    return item.count > 1 ? `${item.count} clés vendues : ${games}` : `Clé vendue : ${games}`;
};

const close = ({ restoreFocus = false } = {}) => {
    open.value = false;

    if (restoreFocus) {
        trigger.value?.focus();
    }
};

const markAllRead = () =>
    router.post(route('seller.notifications.read-all'), {}, { preserveScroll: true, preserveState: true });

const onKeydown = (event) => {
    if (open.value && event.key === 'Escape') {
        close({ restoreFocus: true });
    }
};

const onPointerDown = (event) => {
    if (open.value && root.value && !root.value.contains(event.target)) {
        close();
    }
};

onMounted(() => {
    document.addEventListener('keydown', onKeydown);
    document.addEventListener('pointerdown', onPointerDown);
});

onBeforeUnmount(() => {
    document.removeEventListener('keydown', onKeydown);
    document.removeEventListener('pointerdown', onPointerDown);
});
</script>

<template>
    <div v-if="feed" ref="root" class="relative">
        <button
            ref="trigger"
            type="button"
            class="gg-focus relative inline-flex min-h-11 min-w-11 items-center justify-center rounded-md border border-gg-border text-gg-ink hover:bg-gg-raised"
            aria-controls="notifications-vente"
            :aria-expanded="open"
            :aria-label="label"
            @click="open = !open"
        >
            <svg
                class="h-5 w-5"
                viewBox="0 0 24 24"
                fill="none"
                stroke="currentColor"
                stroke-width="2"
                stroke-linecap="round"
                stroke-linejoin="round"
                aria-hidden="true"
            >
                <path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9" />
                <path d="M10.3 21a1.94 1.94 0 0 0 3.4 0" />
            </svg>

            <span
                v-if="unread > 0"
                class="absolute -right-1.5 -top-1.5 inline-flex h-5 min-w-5 items-center justify-center rounded-full bg-gg-lime px-1 text-xs font-bold text-gg-bg"
                aria-hidden="true"
            >
                {{ unread > 99 ? '99+' : unread }}
            </span>
        </button>

        <div
            v-show="open"
            id="notifications-vente"
            class="fixed inset-x-4 top-[4.25rem] z-40 rounded-lg border border-gg-border bg-gg-surface shadow-xl sm:absolute sm:inset-x-auto sm:right-0 sm:top-full sm:mt-2 sm:w-96"
        >
            <div
                class="flex items-center justify-between gap-3 border-b border-gg-border px-4 py-2"
            >
                <h2 class="font-gg-display text-base font-semibold text-gg-ink">
                    Notifications
                </h2>

                <button
                    v-if="unread > 0"
                    type="button"
                    class="gg-link"
                    @click="markAllRead"
                >
                    Tout marquer comme lu
                </button>
            </div>

            <p
                v-if="feed.items.length === 0"
                class="px-4 py-6 text-center text-sm text-gg-soft"
            >
                Aucune vente pour le moment. Tu seras prévenu ici dès qu'une de
                tes clés est vendue.
            </p>

            <ul
                v-else
                class="max-h-[60vh] divide-y divide-gg-border overflow-y-auto"
            >
                <li v-for="item in feed.items" :key="item.id">
                    <Link
                        :href="route('seller.notifications.read', item.id)"
                        method="patch"
                        as="button"
                        @click="close()"
                        class="gg-focus flex min-h-11 w-full items-start gap-3 px-4 py-3 text-left hover:bg-gg-raised"
                    >
                        <span
                            class="mt-1.5 h-2.5 w-2.5 shrink-0 rounded-full"
                            :class="item.read ? 'border border-gg-border' : 'bg-gg-lime'"
                            aria-hidden="true"
                        />

                        <span class="min-w-0 flex-1">
                            <span
                                class="block break-words text-sm"
                                :class="item.read ? 'text-gg-soft' : 'font-medium text-gg-ink'"
                            >
                                <span v-if="!item.read" class="sr-only">Non lue. </span>
                                {{ summary(item) }}
                            </span>
                            <span class="mt-1 block text-xs text-gg-faint">
                                Gains : {{ formatCurrency(item.earnings) }}
                                · {{ formatDateTime(item.created_at) }}
                            </span>
                        </span>
                    </Link>
                </li>
            </ul>
        </div>
    </div>
</template>
