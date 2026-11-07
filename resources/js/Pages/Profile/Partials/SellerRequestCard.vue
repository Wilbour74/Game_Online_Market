<script setup>
import Panel from '@/Components/Account/Panel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import { useForm, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

const page = usePage();
const user = computed(() => page.props.auth.user);

// `approved` sur un simple acheteur : un admin lui a retire le role vendeur.
const visible = computed(
    () => user.value.role === 'user' && user.value.seller_status !== 'approved',
);

const form = useForm({});

const submit = () =>
    form.post(route('profile.seller-request.store'), { preserveScroll: true });
</script>

<template>
    <Panel v-if="visible" title="Devenir vendeur">
        <p
            v-if="user.seller_status === 'pending'"
            class="text-sm text-gg-soft"
        >
            Votre demande est en attente de validation par un administrateur.
        </p>

        <form v-else @submit.prevent="submit">
            <p class="text-sm text-gg-soft">
                <template v-if="user.seller_status === 'rejected'">
                    Votre précédente demande a été refusée. Vous pouvez en
                    déposer une nouvelle.
                </template>
                <template v-else>
                    Vendez vos clés de jeux sur ggdeals. Votre demande sera
                    examinée par un administrateur.
                </template>
            </p>

            <PrimaryButton class="mt-4" :disabled="form.processing">
                Devenir vendeur
            </PrimaryButton>
        </form>
    </Panel>
</template>
