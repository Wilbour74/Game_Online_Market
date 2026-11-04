import { router } from '@inertiajs/vue3';
import { ref } from 'vue';

export const globalNotice = ref(null);

export const dismissGlobalNotice = () => {
    globalNotice.value = null;
};

/** Une visite a echoue sans reponse exploitable, typiquement une coupure reseau. */
export const showNoticeOnException = () => {
    router.on('exception', (event) => {
        event.preventDefault();

        globalNotice.value =
            'Le serveur ne répond pas. Vérifiez votre connexion, puis réessayez.';
    });

    router.on('start', dismissGlobalNotice);
};
