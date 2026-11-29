<script setup>
import GameSearch from '@/Components/Account/GameSearch.vue';
import LauncherField from '@/Components/Account/LauncherField.vue';
import Panel from '@/Components/Account/Panel.vue';
import PriceSuggestion from '@/Components/Account/PriceSuggestion.vue';
import FormField from '@/Components/FormField.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import { useForm } from '@inertiajs/vue3';
import { ref, watch } from 'vue';

defineProps({
    // Liste fermée du serveur : `[{ value, label }]`.
    launchers: {
        type: Array,
        required: true,
    },
});

const game = ref(null);

const form = useForm({
    game_id: null,
    launcher: '',
    code: '',
    price: '',
    promotion: '',
}).transform((data) => ({
    ...data,
    promotion: data.promotion === '' ? null : data.promotion,
}));

watch(game, (value) => {
    form.game_id = value?.id ?? null;
    form.clearErrors('game_id');
});

const submit = () => {
    form.post(route('seller.keys.store'), {
        preserveScroll: true,
        onSuccess: () => {
            form.reset();
            game.value = null;
        },
    });
};
</script>

<template>
    <Panel title="Ajouter une clé">
        <!-- `novalidate` : le jeu n'a pas de contrôle natif, le serveur valide tout. -->
        <form class="max-w-xl space-y-4" novalidate @submit.prevent="submit">
            <GameSearch
                id="nouvelle-cle-jeu"
                v-model="game"
                :error="form.errors.game_id"
            />

            <LauncherField
                id="nouvelle-cle-launcher"
                v-model="form.launcher"
                :launchers="launchers"
                :error="form.errors.launcher"
            />

            <FormField
                id="nouvelle-cle-code"
                v-model="form.code"
                label="Code de la clé"
                type="text"
                class="font-gg-mono"
                autocomplete="off"
                spellcheck="false"
                :error="form.errors.code"
            />

            <div class="grid gap-4 sm:grid-cols-2">
                <FormField
                    id="nouvelle-cle-prix"
                    v-model="form.price"
                    label="Prix (EUR)"
                    type="number"
                    min="0.01"
                    step="0.01"
                    class="font-gg-mono"
                    :error="form.errors.price"
                />

                <FormField
                    id="nouvelle-cle-promotion"
                    v-model="form.promotion"
                    label="Promotion en % (facultatif)"
                    type="number"
                    min="1"
                    max="100"
                    step="1"
                    class="font-gg-mono"
                    :error="form.errors.promotion"
                />
            </div>

            <PriceSuggestion
                :game-id="form.game_id"
                :launcher="form.launcher"
                @use="(price) => (form.price = price.toFixed(2))"
            />

            <PrimaryButton :disabled="form.processing">
                Mettre en vente
            </PrimaryButton>
        </form>
    </Panel>
</template>
