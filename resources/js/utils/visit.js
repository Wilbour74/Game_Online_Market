import { router } from '@inertiajs/vue3';

/**
 * Recharge la page courante avec ses filtres dans l'URL. Les filtres vides sont
 * retires, et la pagination repart de la premiere page.
 */
export const visitWithFilters = (routeName, filters, options = {}) => {
    const query = Object.fromEntries(
        Object.entries(filters).filter(
            ([, value]) => value !== '' && value !== null && value !== undefined,
        ),
    );

    router.get(route(routeName), query, {
        preserveState: true,
        preserveScroll: true,
        ...options,
    });
};
