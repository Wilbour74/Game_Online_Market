/**
 * Centimes entiers d'un prix en euros, ou null s'il n'est pas un nombre.
 * Arrondi : 0,29 vaut 0.28999999999999998 en flottant.
 */
const toCents = (price) => {
    if (price === null || price === undefined || price === '') {
        return null;
    }

    const number = Number(price);

    return Number.isFinite(number) ? Math.round(number * 100) : null;
};

/**
 * Réduction par rapport au prix CheapShark, dès qu'une offre le bat : la même
 * règle que le filtre « En réduction ». Le calcul se fait en centimes entiers,
 * sans flottant : 100 € → 71 € donne bien 29, et non 28. Arrondie à l'entier
 * inférieur, pour ne jamais annoncer plus que la réduction réelle ; 0 veut dire
 * moins de 1 %. Null sans réduction.
 */
export const discountPercent = (initialPrice, lowestPrice) => {
    const initial = toCents(initialPrice);
    const lowest = toCents(lowestPrice);

    if (initial === null || lowest === null || initial <= 0 || lowest >= initial) {
        return null;
    }

    return Math.floor(((initial - lowest) * 100) / initial);
};

/**
 * Texte du badge. Sous 1 %, « -1 % max » garde le signe moins des autres
 * badges et reste vrai (la réduction est d'au plus 1 %) ; « < -1 % » se lirait
 * comme une réduction de plus de 1 %, l'inverse de la réalité.
 */
export const discountBadge = (percent) => (percent >= 1 ? `-${percent} %` : '-1 % max');

export const discountSpoken = (percent) =>
    (percent >= 1 ? `Réduction de ${percent} %` : 'Réduction de moins de 1 %');
