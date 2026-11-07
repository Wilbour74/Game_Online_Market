<template>
    <main class="mx-auto max-w-7xl px-4 py-10 sm:px-6 lg:px-8">
        <h1 class="mb-8 text-3xl font-bold text-gray-900">Catalogue des jeux</h1>

        <div class="grid grid-cols-1 gap-6 sm:grid-cols-2 lg:grid-cols-4">
            <article
                v-for="game in games.data"
                :key="game.id"
                class="overflow-hidden rounded-lg bg-white shadow transition hover:-translate-y-1 hover:shadow-lg"
            >
                <img
                    v-if="game.image"
                    :src="game.image"
                    :alt="`Couverture de ${game.name}`"
                    loading="lazy"
                    class="aspect-[3/4] w-full object-cover"
                />
                <div
                    v-else
                    class="flex aspect-[3/4] items-center justify-center bg-gray-100 text-gray-500"
                >
                    Image indisponible
                </div>

                <div class="p-4">
                    <h2 class="truncate text-lg font-semibold text-gray-900" :title="game.name">
                        {{ game.name }}
                    </h2>
                    <div class="mt-3 flex flex-wrap gap-2">
                        <span
                            v-for="type in game.types ?? []"
                            :key="type.id"
                            class="rounded-full bg-indigo-50 px-3 py-1 text-sm text-indigo-700"
                        >
                            {{ type.name }}
                        </span>
                        <span v-if="!game.types?.length" class="text-sm text-gray-500">
                            Aucun type
                        </span>
                    </div>
                </div>
            </article>
        </div>
    </main>
</template>

<script setup>
defineProps({
    games: {
        type: Object,
        default: () => ({ data: [] }),
    },
});
</script>