<script setup>
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import { errorId } from '@/utils/forms';

/*
 * Choix du launcher d'activation d'une clé, dans la liste fermée envoyée par
 * le serveur (`Launcher::options()`). Sans choix, la valeur reste vide et le
 * serveur répond « obligatoire » : pas de launcher deviné à la place du vendeur.
 */
const model = defineModel({
    type: String,
    default: '',
});

defineProps({
    id: {
        type: String,
        required: true,
    },
    launchers: {
        type: Array,
        required: true,
    },
    error: {
        type: String,
        default: null,
    },
});
</script>

<template>
    <div>
        <InputLabel :for="id" value="Launcher d'activation" />

        <select
            :id="id"
            v-model="model"
            required
            aria-required="true"
            class="mt-1 block min-h-11 w-full rounded-md bg-gg-raised text-gg-ink"
            :class="
                error
                    ? 'border-gg-danger focus:border-gg-danger focus:ring-gg-danger'
                    : 'border-gg-field focus:border-gg-lime focus:ring-gg-lime'
            "
            :aria-invalid="error ? 'true' : undefined"
            :aria-describedby="error ? errorId(id) : undefined"
        >
            <option value="" disabled>Choisissez un launcher</option>
            <option
                v-for="launcher in launchers"
                :key="launcher.value"
                :value="launcher.value"
            >
                {{ launcher.label }}
            </option>
        </select>

        <InputError class="mt-2" :field-id="id" :message="error" />
    </div>
</template>
