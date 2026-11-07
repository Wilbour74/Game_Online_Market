<script setup>
import { errorId } from '@/utils/forms';

defineProps({
    message: {
        type: String,
    },
    // Id du champ concerne : relie ce message a son `aria-describedby`.
    fieldId: {
        type: String,
        default: null,
    },
});
</script>

<template>
    <div v-show="message">
        <p
            :id="fieldId ? errorId(fieldId) : undefined"
            role="alert"
            class="text-sm text-gg-danger"
        >
            {{ message }}
        </p>
    </div>
</template>
