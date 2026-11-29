<script setup>
import InputError from '@/Components/InputError.vue';
import GameThumb from '@/Components/Account/GameThumb.vue';
import Panel from '@/Components/Account/Panel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import AccountLayout from '@/Layouts/AccountLayout.vue';
import { errorId } from '@/utils/forms';
import { formatDate } from '@/utils/format';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps({
    order: {
        type: Object,
        required: true,
    },
    line: {
        type: Object,
        required: true,
    },
    reasons: {
        type: Array,
        required: true,
    },
    limits: {
        type: Object,
        required: true,
    },
    guarantee_ends_at: {
        type: String,
        default: null,
    },
    respond_within_hours: {
        type: Number,
        required: true,
    },
    store_url: {
        type: String,
        required: true,
    },
});

const form = useForm({
    reason: '',
    description: '',
    screenshot: null,
});

const remaining = computed(() => props.limits.description_max - form.description.length);

const submit = () => form.post(props.store_url, { forceFormData: true });

const pickFile = (event) => {
    form.screenshot = event.target.files?.[0] ?? null;
};
</script>

<template>
    <Head title="Signaler un problème" />

    <AccountLayout
        title="Signaler un problème"
        :description="`Commande #${order.id} · garantie ggdeals`"
    >
        <template #actions>
            <Link :href="order.url" class="gg-btn-secondary self-start">
                Retour à la commande
            </Link>
        </template>

        <Panel>
            <div class="flex items-center gap-3">
                <GameThumb :src="line.game_image" />
                <div class="min-w-0">
                    <p class="break-words font-medium text-gg-ink">{{ line.game_name }}</p>
                    <p class="text-sm text-gg-faint">
                        À activer sur {{ line.launcher_label }} · Vendu par {{ line.seller_name }}
                    </p>
                </div>
            </div>
        </Panel>

        <Panel title="Avant de signaler">
            <ul class="list-disc space-y-2 pl-5 text-sm text-gg-soft">
                <li>
                    Vérifie que tu actives la clé sur le bon launcher : {{ line.launcher_label }}.
                    <a
                        :href="route('activation.show', { launcher: line.launcher })"
                        target="_blank"
                        rel="noopener"
                        class="gg-focus rounded-sm text-gg-ink underline underline-offset-2 hover:text-gg-lime"
                    >
                        Voir le guide d’activation {{ line.launcher_label }}
                        <span class="sr-only">(s’ouvre dans un nouvel onglet)</span>
                    </a>
                </li>
                <li>
                    Ne partage jamais ta clé en dehors de ggdeals : ni sur un forum, ni par
                    message, ni sur ta capture.
                </li>
                <li v-if="guarantee_ends_at">
                    Tu peux signaler cette clé jusqu’au {{ formatDate(guarantee_ends_at) }}.
                    Une clé ne se signale qu’une seule fois.
                </li>
            </ul>
        </Panel>

        <Panel>
            <form class="space-y-6" novalidate @submit.prevent="submit">
                <p
                    v-if="form.errors.report"
                    role="alert"
                    class="rounded-md border border-gg-danger p-3 text-sm text-gg-danger"
                >
                    {{ form.errors.report }}
                </p>

                <fieldset
                    :aria-describedby="form.errors.reason ? errorId('reason') : undefined"
                >
                    <legend class="font-medium text-gg-ink">Quel est le problème ?</legend>
                    <div class="mt-2 space-y-1">
                        <label
                            v-for="(reason, index) in reasons"
                            :key="reason.value"
                            class="flex min-h-11 cursor-pointer items-center gap-3 rounded-md px-2 text-sm text-gg-ink hover:bg-gg-raised"
                        >
                            <input
                                v-model="form.reason"
                                type="radio"
                                name="reason"
                                :value="reason.value"
                                :aria-invalid="index === 0 && form.errors.reason ? 'true' : undefined"
                                class="h-5 w-5 border-gg-field bg-gg-raised text-gg-lime focus:ring-gg-lime"
                            />
                            {{ reason.label }}
                        </label>
                    </div>
                    <InputError class="mt-1" field-id="reason" :message="form.errors.reason" />
                </fieldset>

                <div>
                    <label for="description" class="block font-medium text-gg-ink">
                        Décris le problème
                    </label>
                    <textarea
                        id="description"
                        v-model="form.description"
                        rows="5"
                        required
                        :maxlength="limits.description_max"
                        class="mt-2 block w-full rounded-md border-gg-field bg-gg-raised text-gg-ink placeholder-gg-faint focus:border-gg-lime focus:ring-gg-lime"
                        :aria-invalid="form.errors.description ? 'true' : undefined"
                        :aria-describedby="`description-aide${form.errors.description ? ` ${errorId('description')}` : ''}`"
                    />
                    <p id="description-aide" class="mt-1 text-xs text-gg-faint">
                        Indique le message affiché par le launcher. {{ remaining }} caractères restants.
                    </p>
                    <InputError class="mt-1" field-id="description" :message="form.errors.description" />
                </div>

                <div>
                    <label for="screenshot" class="block font-medium text-gg-ink">
                        Capture du message d’erreur (facultatif)
                    </label>
                    <input
                        id="screenshot"
                        type="file"
                        accept="image/png,image/jpeg,image/webp"
                        class="mt-2 block w-full text-sm text-gg-soft file:mr-3 file:min-h-11 file:cursor-pointer file:rounded-md file:border file:border-gg-border file:bg-transparent file:px-4 file:text-sm file:font-semibold file:text-gg-ink hover:file:bg-gg-raised"
                        :aria-invalid="form.errors.screenshot ? 'true' : undefined"
                        :aria-describedby="`screenshot-aide${form.errors.screenshot ? ` ${errorId('screenshot')}` : ''}`"
                        @change="pickFile"
                    />
                    <p id="screenshot-aide" class="mt-1 text-xs text-gg-faint">
                        Image JPG, PNG ou WebP de {{ limits.screenshot_max_mb }} Mo au plus. Elle n’est visible que
                        par toi, le vendeur concerné et l’équipe ggdeals.
                    </p>
                    <InputError class="mt-1" field-id="screenshot" :message="form.errors.screenshot" />
                </div>

                <div class="flex flex-wrap items-center gap-3">
                    <PrimaryButton :disabled="form.processing">
                        {{ form.processing ? 'Envoi…' : 'Envoyer mon signalement' }}
                    </PrimaryButton>
                    <p class="text-xs text-gg-faint">
                        {{ line.seller_name === 'ggdeals' ? 'ggdeals' : 'Le vendeur' }} a
                        {{ respond_within_hours }} h pour répondre.
                    </p>
                </div>
            </form>
        </Panel>
    </AccountLayout>
</template>
