<script setup>
import Panel from '@/Components/Account/Panel.vue';
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

const page = usePage();
const user = computed(() => page.props.auth.user);

// `approved` sur un simple acheteur : un admin lui a retire le role vendeur.
const visible = computed(
    () => user.value.role === 'user' && user.value.seller_status !== 'approved',
);

const href = computed(() => route('profile.seller-request.create'));
</script>

<template>
    <Panel v-if="visible" title="Devenir vendeur">
        <p
            v-if="user.seller_status === 'pending'"
            class="text-sm text-gg-soft"
        >
            Ta demande est en attente de validation par un administrateur.
        </p>

        <template v-else>
            <p class="text-sm text-gg-soft">
                <template v-if="user.seller_status === 'rejected'">
                    Ta précédente demande a été refusée. Tu peux en déposer une
                    nouvelle : ton dossier est conservé, corrige-le avant de
                    l'envoyer.
                </template>
                <template v-else>
                    Vends tes clés de jeux sur ggdeals. L'inscription se fait en
                    4 étapes et ta demande sera examinée par un administrateur.
                </template>
            </p>

            <Link :href="href" class="gg-btn-primary mt-4">
                {{
                    user.seller_status === 'rejected'
                        ? 'Déposer une nouvelle demande'
                        : 'Devenir vendeur'
                }}
            </Link>
        </template>
    </Panel>
</template>
