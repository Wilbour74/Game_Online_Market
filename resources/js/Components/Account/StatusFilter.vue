<script setup>
import SelectInput from '@/Components/Account/SelectInput.vue';
import InputLabel from '@/Components/InputLabel.vue';
import { visitWithFilters } from '@/utils/visit';
import { computed } from 'vue';

const props = defineProps({
    routeName: {
        type: String,
        required: true,
    },
    options: {
        type: Array,
        required: true,
    },
    status: {
        type: String,
        default: null,
    },
});

const allOptions = computed(() => [
    { value: '', label: 'Tous les statuts' },
    ...props.options,
]);

const update = (status) => visitWithFilters(props.routeName, { status });
</script>

<template>
    <div class="w-full sm:w-64">
        <InputLabel for="filtre-statut" value="Filtrer par statut" />
        <SelectInput
            id="filtre-statut"
            class="mt-1 block w-full"
            :model-value="status ?? ''"
            :options="allOptions"
            @update:model-value="update"
        />
    </div>
</template>
