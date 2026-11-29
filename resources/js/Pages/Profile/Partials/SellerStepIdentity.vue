<script setup>
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import FormField from '@/Components/FormField.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import { errorId } from '@/utils/forms';
import { Link, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';

const props = defineProps({
    profile: {
        type: Object,
        required: true,
    },
    backHref: {
        type: String,
        required: true,
    },
});

const MAX_BYTES = 5 * 1024 * 1024;

const professional = props.profile.type === 'professional';

const form = useForm({
    firstname: props.profile.firstname ?? '',
    lastname: props.profile.lastname ?? '',
    birth_date: props.profile.birth_date ?? '',
    address_line: props.profile.address_line ?? '',
    postal_code: props.profile.postal_code ?? '',
    city: props.profile.city ?? '',
    phone: props.profile.phone ?? '',
    pseudo: props.profile.pseudo ?? '',
    company_name: props.profile.company_name ?? '',
    siren: props.profile.siren ?? '',
    contact_email: props.profile.contact_email ?? '',
    identity_document: null,
});

const fileInput = ref(null);

const pick = (event) => {
    const file = event.target.files?.[0] ?? null;

    form.clearErrors('identity_document');
    form.identity_document = file;

    // Le serveur vérifie aussi : ce contrôle évite seulement un envoi inutile.
    if (file && file.size > MAX_BYTES) {
        form.identity_document = null;
        event.target.value = '';
        form.setError('identity_document', 'La pièce d\'identité ne doit pas dépasser 5 Mo.');
    }
};

const submit = () =>
    form.post(route('profile.seller-request.step', 2), {
        forceFormData: true,
        preserveScroll: true,
    });
</script>

<template>
    <form class="space-y-6" novalidate @submit.prevent="submit">
        <template v-if="professional">
            <div class="grid gap-6 sm:grid-cols-2">
                <FormField
                    id="company_name"
                    v-model="form.company_name"
                    label="Raison sociale"
                    type="text"
                    required
                    autocomplete="organization"
                    :error="form.errors.company_name"
                />
                <FormField
                    id="siren"
                    v-model="form.siren"
                    label="SIREN (9 chiffres)"
                    type="text"
                    inputmode="numeric"
                    required
                    autocomplete="off"
                    :error="form.errors.siren"
                />
            </div>

            <FormField
                id="contact_email"
                v-model="form.contact_email"
                label="E-mail de contact"
                type="email"
                required
                autocomplete="email"
                :error="form.errors.contact_email"
            />
        </template>

        <FormField
            v-else
            id="pseudo"
            v-model="form.pseudo"
            label="Pseudo public"
            type="text"
            required
            autocomplete="nickname"
            :error="form.errors.pseudo"
        >
            <template #after>
                <p class="mt-2 text-sm text-gg-faint">
                    C'est le seul nom que verront les acheteurs, jamais ton identité. Évite ton vrai nom.
                </p>
            </template>
        </FormField>

        <div class="grid gap-6 sm:grid-cols-2">
            <FormField
                id="firstname"
                v-model="form.firstname"
                label="Prénom"
                type="text"
                required
                autocomplete="given-name"
                :error="form.errors.firstname"
            />
            <FormField
                id="lastname"
                v-model="form.lastname"
                label="Nom"
                type="text"
                required
                autocomplete="family-name"
                :error="form.errors.lastname"
            />
        </div>

        <FormField
            id="birth_date"
            v-model="form.birth_date"
            label="Date de naissance"
            type="date"
            required
            autocomplete="bday"
            :error="form.errors.birth_date"
        />

        <div class="space-y-6">
            <FormField
                id="address_line"
                v-model="form.address_line"
                :label="professional ? 'Adresse de l\'entreprise' : 'Adresse'"
                type="text"
                required
                autocomplete="street-address"
                :error="form.errors.address_line"
            >
                <template v-if="professional" #after>
                    <p class="mt-2 text-sm text-gg-faint">
                        Pour un vendeur professionnel, cette adresse est affichée sur ses offres.
                    </p>
                </template>
            </FormField>

            <div class="grid gap-6 sm:grid-cols-2">
                <FormField
                    id="postal_code"
                    v-model="form.postal_code"
                    label="Code postal"
                    type="text"
                    inputmode="numeric"
                    required
                    autocomplete="postal-code"
                    :error="form.errors.postal_code"
                />
                <FormField
                    id="city"
                    v-model="form.city"
                    label="Ville"
                    type="text"
                    required
                    autocomplete="address-level2"
                    :error="form.errors.city"
                />
            </div>
        </div>

        <FormField
            id="phone"
            v-model="form.phone"
            label="Téléphone"
            type="tel"
            required
            autocomplete="tel"
            :error="form.errors.phone"
        />

        <div>
            <InputLabel for="identity_document" value="Pièce d'identité" />
            <p :id="'identity_document-aide'" class="mt-1 text-sm text-gg-faint">
                PDF, JPG ou PNG, 5 Mo au plus. Elle n'est lisible que par l'équipe ggdeals.
                <template v-if="profile.has_document">
                    Une pièce est déjà enregistrée : choisis un fichier seulement pour la remplacer.
                </template>
            </p>
            <input
                id="identity_document"
                ref="fileInput"
                type="file"
                accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png"
                class="mt-2 block min-h-11 w-full text-sm text-gg-soft file:mr-4 file:min-h-11 file:rounded-md file:border-0 file:bg-gg-raised file:px-4 file:text-gg-ink"
                :required="!profile.has_document"
                :aria-invalid="form.errors.identity_document ? 'true' : undefined"
                :aria-describedby="
                    [form.errors.identity_document ? errorId('identity_document') : null, 'identity_document-aide']
                        .filter(Boolean)
                        .join(' ')
                "
                @change="pick"
            />
            <InputError
                class="mt-2"
                field-id="identity_document"
                :message="form.errors.identity_document"
            />
            <progress
                v-if="form.progress"
                class="mt-2 w-full"
                :value="form.progress.percentage"
                max="100"
            >
                {{ form.progress.percentage }} %
            </progress>
        </div>

        <div class="flex flex-wrap justify-between gap-3">
            <Link :href="backHref" class="gg-btn-secondary">Retour</Link>
            <PrimaryButton :disabled="form.processing">Continuer</PrimaryButton>
        </div>
    </form>
</template>
