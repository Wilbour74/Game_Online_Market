<script setup>
import Checkbox from '@/Components/Checkbox.vue';
import InputError from '@/Components/InputError.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import { useForm } from '@inertiajs/vue3';

const props = defineProps({
    enabled: {
        type: Boolean,
        required: true,
    },
});

const form = useForm({
    sale_emails_enabled: props.enabled,
});
</script>

<template>
    <section>
        <header>
            <h2 class="font-gg-display text-lg font-semibold text-gg-ink">
                Notifications de vente
            </h2>

            <p class="mt-1 text-sm text-gg-soft">
                Quand une de tes clés est vendue, tu la retrouves toujours dans
                la cloche de ton espace vendeur. Tu peux choisir de ne plus
                recevoir l'e-mail.
            </p>
        </header>

        <form
            class="mt-6 space-y-4"
            @submit.prevent="
                form.patch(route('profile.notifications.update'), {
                    preserveScroll: true,
                })
            "
        >
            <label
                for="sale_emails_enabled"
                class="flex min-h-11 items-center gap-3 text-sm text-gg-ink"
            >
                <Checkbox
                    id="sale_emails_enabled"
                    v-model:checked="form.sale_emails_enabled"
                />
                Recevoir un e-mail à chaque vente
            </label>

            <InputError :message="form.errors.sale_emails_enabled" />

            <PrimaryButton :disabled="form.processing">
                Enregistrer
            </PrimaryButton>
        </form>
    </section>
</template>
