const FOCUSABLE = 'a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])';

/**
 * Garde le focus dans `container` tant que `active()` est vrai : `Tab` sur le
 * dernier élément repart du premier, `Maj+Tab` sur le premier (ou sur
 * `start`, l'élément qui reçoit le focus à l'ouverture) va au dernier. `Échap`
 * appelle `onEscape`. Renvoie le gestionnaire `keydown` à poser sur le conteneur.
 */
export function useFocusTrap(container, { active, start = null, onEscape = () => {} }) {
    return (event) => {
        if (!active()) {
            return;
        }

        if (event.key === 'Escape') {
            // Empêche aussi un champ de recherche de se vider.
            event.preventDefault();
            onEscape();

            return;
        }

        if (event.key !== 'Tab' || !container.value) {
            return;
        }

        const focusable = [...container.value.querySelectorAll(FOCUSABLE)]
            .filter((el) => el.getClientRects().length > 0);
        const first = focusable[0];
        const last = focusable[focusable.length - 1];
        const current = document.activeElement;

        if (event.shiftKey && (current === first || current === start?.value)) {
            event.preventDefault();
            last?.focus();
        } else if (!event.shiftKey && current === last) {
            event.preventDefault();
            first?.focus();
        }
    };
}
