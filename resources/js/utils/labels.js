const STATUS_LABELS = {
    available: 'Disponible',
    reserved: 'Réservée',
    sold: 'Vendue',
    paid: 'Payée',
    'awaiting payment': 'En attente de paiement',
    expired: 'Expirée',
    open: 'Ouvert',
    seller_replied: 'Réponse du vendeur',
    refunded: 'Remboursé',
    replaced: 'Clé remplacée',
    rejected: 'Rejeté',
};

const ROLE_LABELS = {
    user: 'Acheteur',
    seller: 'Vendeur',
    admin: 'Administrateur',
};

const SELLER_STATUS_LABELS = {
    pending: 'Demande en attente',
    approved: 'Demande approuvée',
    rejected: 'Demande refusée',
};

export const statusLabel = (status) => STATUS_LABELS[status] ?? status;

export const roleLabel = (role) => ROLE_LABELS[role] ?? role;

export const sellerStatusLabel = (status) =>
    SELLER_STATUS_LABELS[status] ?? status;

const toOptions = (statuses) =>
    statuses.map((value) => ({ value, label: statusLabel(value) }));

export const KEY_STATUS_OPTIONS = toOptions(['available', 'reserved', 'sold']);

export const ORDER_STATUS_OPTIONS = toOptions(['paid', 'awaiting payment', 'expired']);

export const ROLE_OPTIONS = Object.entries(ROLE_LABELS).map(
    ([value, label]) => ({ value, label }),
);
