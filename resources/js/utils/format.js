const LOCALE = 'fr-FR';

const currency = new Intl.NumberFormat(LOCALE, {
    style: 'currency',
    currency: 'EUR',
});

const compactCurrency = new Intl.NumberFormat(LOCALE, {
    style: 'currency',
    currency: 'EUR',
    notation: 'compact',
    maximumFractionDigits: 1,
});

const integer = new Intl.NumberFormat(LOCALE);

const percent = new Intl.NumberFormat(LOCALE, {
    style: 'percent',
    maximumFractionDigits: 0,
});

const date = new Intl.DateTimeFormat(LOCALE, { dateStyle: 'medium' });

const dateTime = new Intl.DateTimeFormat(LOCALE, {
    dateStyle: 'medium',
    timeStyle: 'short',
});

const shortDay = new Intl.DateTimeFormat(LOCALE, {
    day: 'numeric',
    month: 'short',
});

const longDay = new Intl.DateTimeFormat(LOCALE, { dateStyle: 'long' });

const toDate = (value) => {
    if (!value) {
        return null;
    }

    const parsed = new Date(value);

    return Number.isNaN(parsed.getTime()) ? null : parsed;
};

// 'YYYY-MM-DD' est lu comme de l'UTC par Date : on reste sur le jour local.
const toLocalDay = (value) => {
    const [year, month, day] = String(value).split('-').map(Number);

    return new Date(year, month - 1, day);
};

export const formatCurrency = (value) => currency.format(Number(value ?? 0));

export const formatCompactCurrency = (value) =>
    compactCurrency.format(Number(value ?? 0));

export const formatNumber = (value) => integer.format(Number(value ?? 0));

export const formatPercent = (ratio) => percent.format(ratio);

export const formatPeriod = (days) => `Sur ${days} jours`;

export const formatDate = (value) => {
    const parsed = toDate(value);

    return parsed ? date.format(parsed) : '—';
};

export const formatDateTime = (value) => {
    const parsed = toDate(value);

    return parsed ? dateTime.format(parsed) : '—';
};

export const formatShortDay = (value) => shortDay.format(toLocalDay(value));

export const formatLongDay = (value) => longDay.format(toLocalDay(value));

// Rang à la française : « 1re », puis « 2e », « 3e »…
export const formatRank = (position) =>
    position === 1 ? '1re' : `${formatNumber(position)}e`;

const ratingFormat = new Intl.NumberFormat(LOCALE, {
    minimumFractionDigits: 1,
    maximumFractionDigits: 1,
});

/** « 4,6 » : la note moyenne, toujours avec une décimale. */
export const formatRating = (value) => ratingFormat.format(Number(value ?? 0));

/** « 1 vente », « 38 ventes ». */
export const formatSales = (count) =>
    `${integer.format(count)} ${count > 1 ? 'ventes' : 'vente'}`;

/**
 * Temps restant avant une échéance : « Il reste 2 j 5 h », « Il reste 41 h »,
 * « Il reste moins d’1 h » ou « Échéance dépassée ».
 */
export const formatRemaining = (value, now = Date.now()) => {
    const target = toDate(value);

    if (!target) {
        return '—';
    }

    const minutes = Math.floor((target.getTime() - now) / 60000);

    if (minutes <= 0) {
        return 'Échéance dépassée';
    }

    if (minutes < 60) {
        return 'Il reste moins d’1 h';
    }

    const hours = Math.floor(minutes / 60);

    return hours >= 48
        ? `Il reste ${Math.floor(hours / 24)} j ${hours % 24} h`
        : `Il reste ${hours} h`;
};
