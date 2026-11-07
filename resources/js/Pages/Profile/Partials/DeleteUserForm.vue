<script setup>
import ConfirmModal from '@/Components/Account/ConfirmModal.vue';
import DangerButton from '@/Components/DangerButton.vue';
import FormField from '@/Components/FormField.vue';
import { useForm } from '@inertiajs/vue3';
import { ref } from 'vue';

const confirmingUserDeletion = ref(false);

const form = useForm({
    password: '',
});

const confirmUserDeletion = () => {
    confirmingUserDeletion.value = true;
};

const deleteUser = () => {
    form.delete(route('profile.destroy'), {
        preserveScroll: true,
        onSuccess: () => closeModal(),
        onFinish: () => form.reset(),
    });
};

const closeModal = () => {
    confirmingUserDeletion.value = false;

    form.clearErrors();
    form.reset();
};
</script>

<template>
    <section class="space-y-6">
        <header>
            <h2 class="font-gg-display text-lg font-semibold text-gg-ink">
                Supprimer le compte
            </h2>

            <p class="mt-1 text-sm text-gg-soft">
                Sans commande ni vente, votre compte est définitivement
                supprimé. Sinon, vos données personnelles sont anonymisées, vos
                clés disponibles retirées, et l'historique est conservé.
            </p>
        </header>

        <DangerButton type="button" @click="confirmUserDeletion">
            Supprimer le compte
        </DangerButton>

        <ConfirmModal
            :show="confirmingUserDeletion"
            title="Voulez-vous vraiment supprimer votre compte ?"
            confirm-label="Supprimer le compte"
            :disabled="form.processing"
            @close="closeModal"
            @confirm="deleteUser"
        >
            <p>
                Cette action est irréversible. Saisissez votre mot de passe pour
                la confirmer.
            </p>

            <FormField
                id="delete-password"
                v-model="form.password"
                label="Mot de passe"
                label-hidden
                type="password"
                placeholder="Mot de passe"
                autocomplete="current-password"
                :error="form.errors.password"
            />
        </ConfirmModal>
    </section>
</template>
