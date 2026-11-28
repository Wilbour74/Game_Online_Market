<script setup>
import Panel from '@/Components/Account/Panel.vue';
import AccountLayout from '@/Layouts/AccountLayout.vue';
import DeleteUserForm from './Partials/DeleteUserForm.vue';
import SellerRequestCard from './Partials/SellerRequestCard.vue';
import UpdatePasswordForm from './Partials/UpdatePasswordForm.vue';
import UpdateProfileInformationForm from './Partials/UpdateProfileInformationForm.vue';
import { Head } from '@inertiajs/vue3';

defineProps({
    mustVerifyEmail: {
        type: Boolean,
    },
    status: {
        type: String,
    },
    seller_rejection_reason: {
        type: String,
        default: null,
    },
});
</script>

<template>
    <Head title="Mon profil" />

    <AccountLayout title="Mon profil">
        <Panel>
            <UpdateProfileInformationForm
                :must-verify-email="mustVerifyEmail"
                :status="status"
                class="max-w-xl"
            />
        </Panel>

        <SellerRequestCard :rejection-reason="seller_rejection_reason" />

        <Panel>
            <UpdatePasswordForm class="max-w-xl" />
        </Panel>

        <Panel>
            <DeleteUserForm class="max-w-xl" />
        </Panel>
    </AccountLayout>
</template>
