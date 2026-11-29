<script setup>
import Checkbox from '@/Components/Checkbox.vue';
import InputError from '@/Components/InputError.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import { errorId } from '@/utils/forms';
import { Link, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps({
    profile: {
        type: Object,
        required: true,
    },
    completing: {
        type: Boolean,
        default: false,
    },
    backHref: {
        type: String,
        required: true,
    },
});

const form = useForm({ legal_keys: false, seller_terms: false });

const typeLabel = computed(() =>
    props.profile.type === 'professional' ? 'Vendeur professionnel' : 'Particulier',
);

const submit = () => form.post(route('profile.seller-request.store'), { preserveScroll: true });
</script>

<template>
    <form class="space-y-6" novalidate @submit.prevent="submit">
        <dl class="grid gap-3 rounded-md border border-gg-border bg-gg-raised p-4 text-sm sm:grid-cols-2" data-test="recap">
            <div>
                <dt class="text-gg-faint">Type de compte</dt>
                <dd class="text-gg-ink">{{ typeLabel }}</dd>
            </div>
            <div>
                <dt class="text-gg-faint">Nom affiché aux acheteurs</dt>
                <dd class="break-words text-gg-ink">
                    {{ profile.type === 'professional' ? profile.company_name : profile.pseudo }}
                </dd>
            </div>
            <div>
                <dt class="text-gg-faint">Identité</dt>
                <dd class="break-words text-gg-ink">{{ profile.firstname }} {{ profile.lastname }}</dd>
            </div>
            <div>
                <dt class="text-gg-faint">IBAN</dt>
                <dd class="font-gg-mono text-gg-ink">{{ profile.iban_masked }}</dd>
            </div>
        </dl>

        <fieldset class="space-y-4">
            <legend class="text-sm font-medium text-gg-soft">Tes engagements</legend>

            <div>
                <label class="flex min-h-11 items-start gap-3 text-sm text-gg-ink">
                    <Checkbox
                        id="legal_keys"
                        v-model:checked="form.legal_keys"
                        class="mt-0.5 shrink-0"
                        :aria-invalid="form.errors.legal_keys ? 'true' : undefined"
                        :aria-describedby="form.errors.legal_keys ? errorId('legal_keys') : undefined"
                    />
                    <span>Je ne vends que des clés obtenues légalement.</span>
                </label>
                <InputError class="mt-1" field-id="legal_keys" :message="form.errors.legal_keys" />
            </div>

            <div>
                <label class="flex min-h-11 items-start gap-3 text-sm text-gg-ink">
                    <Checkbox
                        id="seller_terms"
                        v-model:checked="form.seller_terms"
                        class="mt-0.5 shrink-0"
                        :aria-invalid="form.errors.seller_terms ? 'true' : undefined"
                        :aria-describedby="form.errors.seller_terms ? errorId('seller_terms') : undefined"
                    />
                    <span>J'accepte les conditions vendeur de ggdeals.</span>
                </label>
                <InputError class="mt-1" field-id="seller_terms" :message="form.errors.seller_terms" />
            </div>
        </fieldset>

        <div class="flex flex-wrap justify-between gap-3">
            <Link :href="backHref" class="gg-btn-secondary">Retour</Link>
            <PrimaryButton :disabled="form.processing">
                {{ completing ? 'Valider mon profil vendeur' : 'Envoyer ma demande' }}
            </PrimaryButton>
        </div>
    </form>
</template>
