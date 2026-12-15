import axios from 'axios';
import { defineStore } from 'pinia';

const errorMessage = (error) =>
    error.response?.data?.errors?.offer_id?.[0]
    ?? error.response?.data?.message
    ?? 'Le panier n’a pas pu être mis à jour. Réessaie.';

const importLegacyCart = async () => {
    const stored = localStorage.getItem('ggdeals-cart');

    if (!stored) {
        return;
    }

    let legacyCart;

    try {
        legacyCart = JSON.parse(stored);
    } catch (error) {
        if (!(error instanceof SyntaxError)) {
            throw error;
        }

        localStorage.removeItem('ggdeals-cart');
        return;
    }

    const offerIds = [...new Set(
        (Array.isArray(legacyCart?.items) ? legacyCart.items : [])
            .map((item) => Number(item.offerId))
            .filter((id) => Number.isInteger(id) && id > 0),
    )];

    for (let index = 0; index < offerIds.length; index += 100) {
        await axios.post('/cart/import', {
            offer_ids: offerIds.slice(index, index + 100),
        });
    }

    localStorage.removeItem('ggdeals-cart');
};

export const useCartStore = defineStore('cart', {
    state: () => ({
        items: [],
        // Montants calculés par le serveur : le total est celui que Stripe encaisse.
        subtotal: 0,
        savings: 0,
        serviceFee: 0,
        total: 0,
        authenticated: false,
        loading: false,
        // Dernier chargement en échec : le contenu du panier est inconnu, pas vide.
        loadFailed: false,
        error: null,
        isOpen: false,
    }),

    getters: {
        count: (state) => state.items.length,
        hasOffer: (state) => (offerId) =>
            state.items.some((item) => item.offerId === Number(offerId)),
        hasUnavailable: (state) => state.items.some((item) => !item.available),
    },

    actions: {
        applyServerCart(cart) {
            this.items = cart.items;
            this.subtotal = cart.subtotal;
            this.savings = cart.savings;
            this.serviceFee = cart.service_fee;
            this.total = cart.total;
            this.authenticated = cart.authenticated;
            this.loadFailed = false;
        },

        async load() {
            this.loading = true;
            this.error = null;

            try {
                await importLegacyCart();
                const { data } = await axios.get('/cart/state');
                this.applyServerCart(data);

                return true;
            } catch (error) {
                this.error = errorMessage(error);
                this.loadFailed = true;

                return false;
            } finally {
                this.loading = false;
            }
        },

        async addOffer(offer) {
            this.error = null;

            try {
                const { data } = await axios.post('/cart/items', {
                    offer_id: offer.offerId,
                });
                this.applyServerCart(data);

                return true;
            } catch (error) {
                this.error = errorMessage(error);

                return false;
            } finally {
                this.isOpen = true;
            }
        },

        async removeOffer(offerId) {
            this.error = null;

            try {
                const { data } = await axios.delete(`/cart/items/${Number(offerId)}`);
                this.applyServerCart(data);
            } catch (error) {
                this.error = errorMessage(error);
            }
        },

        async clear() {
            this.error = null;

            try {
                const { data } = await axios.delete('/cart/items');
                this.applyServerCart(data);
            } catch (error) {
                this.error = errorMessage(error);
            }
        },
    },

});
