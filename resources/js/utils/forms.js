import { router } from '@inertiajs/vue3';
import { nextTick } from 'vue';

/** Lien entre un champ (`aria-describedby`) et son message d'erreur. */
export const errorId = (fieldId) => `${fieldId}-erreur`;

/**
 * A chaque echec de validation, le focus va sur le premier champ en erreur du
 * formulaire soumis : d'autres formulaires de la page peuvent garder les leurs.
 * Le marquage `aria-invalid` est pose par `TextInput`, aucun formulaire n'a rien
 * a faire.
 */
export const focusFirstInvalidOnError = () => {
    let submitted = null;

    document.addEventListener('submit', (event) => {
        submitted = event.target;
    });

    router.on('error', async () => {
        const form = submitted;

        // `form.errors` est rempli juste apres cet evenement.
        await nextTick();
        await nextTick();

        form?.querySelector('[aria-invalid="true"]')?.focus();
    });

    router.on('finish', () => {
        submitted = null;
    });
};
