<script setup>
import FormField from '@/Components/FormField.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import { visitWithFilters } from '@/utils/visit';
import { ref } from 'vue';

const props = defineProps({
    routeName: {
        type: String,
        required: true,
    },
    label: {
        type: String,
        required: true,
    },
    search: {
        type: String,
        default: null,
    },
});

const term = ref(props.search ?? '');

const submit = () =>
    visitWithFilters(props.routeName, { search: term.value.trim() });

const clear = () => {
    term.value = '';
    submit();
};
</script>

<template>
    <form
        class="flex flex-col gap-3 sm:flex-row sm:items-end"
        role="search"
        @submit.prevent="submit"
    >
        <FormField
            id="recherche"
            v-model="term"
            class="min-w-0 sm:w-80"
            :label="label"
            type="search"
        />

        <div class="flex gap-3">
            <PrimaryButton>Rechercher</PrimaryButton>
            <SecondaryButton v-if="search" @click="clear">
                Effacer
            </SecondaryButton>
        </div>
    </form>
</template>
