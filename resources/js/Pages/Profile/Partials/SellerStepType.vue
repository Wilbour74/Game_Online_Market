<script setup>
import InputError from '@/Components/InputError.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import { errorId } from '@/utils/forms';
import { useForm } from '@inertiajs/vue3';

const props = defineProps({
    profile: {
        type: Object,
        required: true,
    },
});

const form = useForm({ type: props.profile.type ?? '' });

const options = [
    {
        value: 'individual',
        title: 'Particulier',
        text: 'Tu vends des clés à titre personnel. Les acheteurs ne voient que ton pseudo.',
    },
    {
        value: 'professional',
        title: 'Professionnel',
        text: 'Tu vends dans le cadre d\'une activité commerciale. Ta raison sociale, ton adresse, ton SIREN et ton contact sont affichés sur tes offres.',
    },
];

const submit = () =>
    form.post(route('profile.seller-request.step', 1), {
        preserveScroll: true,
    });
</script>

<template>
    <form novalidate @submit.prevent="submit">
        <fieldset
            :aria-describedby="form.errors.type ? errorId('type') : undefined"
        >
            <legend class="text-sm font-medium text-gg-soft">
                Comment vends-tu ?
            </legend>

            <div class="mt-3 grid gap-3 sm:grid-cols-2">
                <label
                    v-for="(option, index) in options"
                    :key="option.value"
                    class="flex min-h-11 cursor-pointer gap-3 rounded-lg border bg-gg-raised p-4 has-[:checked]:border-gg-lime has-[:focus-visible]:outline has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-gg-lime"
                    :class="form.errors.type ? 'border-gg-danger' : 'border-gg-border'"
                >
                    <input
                        :id="index === 0 ? 'type' : undefined"
                        v-model="form.type"
                        type="radio"
                        name="type"
                        :value="option.value"
                        class="mt-1 h-5 w-5 shrink-0 border-gg-field bg-gg-raised text-gg-lime focus:ring-gg-lime focus:ring-offset-gg-bg"
                        :aria-invalid="form.errors.type ? 'true' : undefined"
                    />
                    <span class="min-w-0">
                        <span class="block font-medium text-gg-ink">{{ option.title }}</span>
                        <span class="mt-1 block text-sm text-gg-soft">{{ option.text }}</span>
                    </span>
                </label>
            </div>

            <InputError class="mt-2" field-id="type" :message="form.errors.type" />
        </fieldset>

        <div class="mt-6 flex justify-end">
            <PrimaryButton :disabled="form.processing">Continuer</PrimaryButton>
        </div>
    </form>
</template>
