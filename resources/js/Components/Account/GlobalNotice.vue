<script setup>
import Notice from '@/Components/Account/Notice.vue';
import { dismissGlobalNotice, globalNotice } from '@/utils/globalNotice';
import { onBeforeUnmount, ref, watch } from 'vue';

// Une modale ouverte rend inerte tout ce qui est hors d'elle : la notice doit
// donc vivre dans le <dialog> pour rester visible et cliquable.
const target = ref('body');

const retarget = () => {
    target.value = document.querySelector('dialog[open]') ?? 'body';
};

const observer = new MutationObserver(retarget);

watch(
    globalNotice,
    (notice) => {
        observer.disconnect();

        if (notice) {
            retarget();
            observer.observe(document.body, {
                subtree: true,
                attributes: true,
                attributeFilter: ['open'],
            });
        }
    },
    { flush: 'sync' },
);

onBeforeUnmount(() => observer.disconnect());
</script>

<template>
    <Teleport v-if="globalNotice" :to="target">
        <div
            class="fixed inset-x-4 bottom-4 z-[60] font-gg-body sm:left-auto sm:w-96"
        >
            <Notice tone="error" dismissible @dismiss="dismissGlobalNotice">
                {{ globalNotice }}
            </Notice>
        </div>
    </Teleport>
</template>
