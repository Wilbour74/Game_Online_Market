<script setup>
import PrimaryButton from '@/Components/PrimaryButton.vue';
import InputError from '@/Components/InputError.vue';
import StarRating from '@/Components/Account/StarRating.vue';
import { errorId } from '@/utils/forms';
import { formatDate } from '@/utils/format';
import { useForm } from '@inertiajs/vue3';
import { computed } from 'vue';

const COMMENT_MAX = 500;

const props = defineProps({
    // Un vendeur de la commande, avec l'état de sa note (voir OrderController).
    seller: {
        type: Object,
        required: true,
    },
});

const form = useForm({
    rating: props.seller.rating,
    comment: props.seller.comment ?? '',
});

const id = computed(() => `rating-${props.seller.seller_id}`);
const isOpen = computed(() => props.seller.state === 'open');
const hasRating = computed(() => props.seller.rating !== null);
const remaining = computed(() => COMMENT_MAX - form.comment.length);

const submit = () => form.put(props.seller.url, { preserveScroll: true });
</script>

<template>
    <section :aria-labelledby="`${id}-titre`" class="py-4 first:pt-0 last:pb-0">
        <h3 :id="`${id}-titre`" class="font-medium text-gg-ink">
            {{ seller.seller_name }}
        </h3>
        <p class="text-sm text-gg-faint">{{ seller.games.join(', ') }}</p>

        <p v-if="seller.state === 'locked'" class="mt-2 text-sm text-gg-soft">
            Tu pourras noter ce vendeur à partir du
            {{ formatDate(seller.opens_at) }}, le temps d’activer ta clé.
        </p>

        <div v-else-if="seller.state === 'closed'" class="mt-2 space-y-2">
            <template v-if="hasRating">
                <StarRating :value="seller.rating" />
                <p v-if="seller.comment" class="whitespace-pre-line break-words text-sm text-gg-soft">
                    {{ seller.comment }}
                </p>
            </template>
            <p class="text-sm text-gg-soft">
                La période de notation est terminée
                <template v-if="!hasRating">: tu n’as pas noté ce vendeur</template>.
            </p>
        </div>

        <form v-else-if="isOpen" class="mt-3 space-y-3" @submit.prevent="submit">
            <fieldset :aria-describedby="form.errors.rating ? errorId(id) : undefined">
                <legend class="text-sm text-gg-soft">
                    Ta note pour {{ seller.seller_name }}
                </legend>
                <div class="mt-1 flex">
                    <label
                        v-for="n in 5"
                        :key="n"
                        class="relative grid h-11 w-11 cursor-pointer place-items-center"
                    >
                        <input
                            v-model="form.rating"
                            type="radio"
                            class="peer sr-only"
                            :name="`${id}-note`"
                            :value="n"
                            :aria-invalid="n === 1 && form.errors.rating ? 'true' : undefined"
                        />
                        <!-- Étoile pleine ou vide : le choix ne repose pas sur la couleur seule. -->
                        <span
                            aria-hidden="true"
                            class="grid h-11 w-11 place-items-center rounded-md text-3xl leading-none transition-colors peer-focus-visible:outline peer-focus-visible:outline-2 peer-focus-visible:outline-offset-0 peer-focus-visible:outline-gg-lime"
                            :class="n <= (form.rating ?? 0) ? 'text-gg-wait' : 'text-gg-faint'"
                        >
                            {{ n <= (form.rating ?? 0) ? '★' : '☆' }}
                        </span>
                        <span class="sr-only">
                            {{ n }} {{ n > 1 ? 'étoiles' : 'étoile' }} sur 5
                        </span>
                    </label>
                </div>
                <p class="mt-1 text-sm text-gg-soft">
                    <template v-if="form.rating">
                        {{ form.rating }} {{ form.rating > 1 ? 'étoiles' : 'étoile' }} sur 5 choisies
                    </template>
                    <template v-else>Aucune étoile choisie</template>
                </p>
                <InputError class="mt-1" :field-id="id" :message="form.errors.rating" />
            </fieldset>

            <div>
                <label :for="`${id}-commentaire`" class="block text-sm text-gg-soft">
                    Commentaire (facultatif)
                </label>
                <textarea
                    :id="`${id}-commentaire`"
                    v-model="form.comment"
                    rows="3"
                    :maxlength="COMMENT_MAX"
                    class="mt-1 block w-full rounded-md border-gg-field bg-gg-raised text-gg-ink placeholder-gg-faint focus:border-gg-lime focus:ring-gg-lime"
                    :aria-invalid="form.errors.comment ? 'true' : undefined"
                    :aria-describedby="`${id}-compteur${form.errors.comment ? ` ${errorId(`${id}-commentaire`)}` : ''}`"
                />
                <p :id="`${id}-compteur`" class="mt-1 text-xs text-gg-faint">
                    {{ remaining }} caractères restants
                </p>
                <InputError class="mt-1" :field-id="`${id}-commentaire`" :message="form.errors.comment" />
            </div>

            <div class="flex flex-wrap items-center gap-3">
                <PrimaryButton :disabled="form.processing">
                    {{ hasRating ? 'Modifier ma note' : 'Envoyer ma note' }}
                </PrimaryButton>
                <p class="text-xs text-gg-faint">
                    Modifiable jusqu’au {{ formatDate(seller.closes_at) }}.
                </p>
            </div>
        </form>
    </section>
</template>
