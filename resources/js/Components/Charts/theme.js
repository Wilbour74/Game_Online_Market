import { statusLabel } from '@/utils/labels';
import {
    ArcElement,
    BarController,
    BarElement,
    CategoryScale,
    Chart,
    LinearScale,
    PieController,
    Tooltip,
} from 'chart.js';

Chart.register(
    ArcElement,
    BarController,
    BarElement,
    CategoryScale,
    LinearScale,
    PieController,
    Tooltip,
);

// Le canvas ne lit pas les classes Tailwind : memes valeurs que `gg` dans
// tailwind.config.js.
export const colors = {
    surface: '#161922',
    raised: '#1E222D',
    border: '#2A2F3B',
    ink: '#EDEFF3',
    soft: '#B4BCC8',
    faint: '#9AA3B2',
    lime: '#B8F23A',
};

Chart.defaults.color = colors.faint;
Chart.defaults.font.family =
    '"IBM Plex Sans", ui-sans-serif, system-ui, sans-serif';

/*
 * Parts de camembert : palette passee dans le validateur dataviz, ordre compris,
 * sur la surface #161922. Le citron et l'attente du theme ne servent pas ici :
 * cote a cote, ils se confondent, y compris en vision normale.
 */
const BLUE = '#3987e5';
const ORANGE = '#d95926';
const AQUA = '#199e70';
const YELLOW = '#c98500';
const MAGENTA = '#d55181';
const GREEN = '#008300';

const CATEGORICAL = [BLUE, ORANGE, AQUA, YELLOW, MAGENTA];
const OTHERS_COLOR = GREEN;

const MAX_SLICES = 6;
const OTHERS_LABEL = 'Autres';

const STATUS_COLORS = {
    available: AQUA,
    reserved: YELLOW,
    sold: BLUE,
    paid: BLUE,
    'awaiting payment': YELLOW,
};

const STATUS_ORDER = Object.keys(STATUS_COLORS);

/** `[{ status, count }]` vers des parts, chaque statut gardant sa couleur. */
export const statusSlices = (rows) =>
    [...rows]
        .sort(
            (a, b) =>
                STATUS_ORDER.indexOf(a.status) - STATUS_ORDER.indexOf(b.status),
        )
        .map(({ status, count }) => ({
            label: statusLabel(status),
            value: Number(count),
            color: STATUS_COLORS[status] ?? OTHERS_COLOR,
        }));

/** `[{ name, revenue }]` vers des parts, « Autres » toujours en dernier. */
export const genreSlices = (rows) => {
    const named = rows.filter(({ name }) => name !== OTHERS_LABEL);
    const others = rows.filter(({ name }) => name === OTHERS_LABEL);

    return [...named, ...others].map(({ name, revenue }, index) => ({
        label: name,
        value: Number(revenue),
        color:
            name === OTHERS_LABEL
                ? OTHERS_COLOR
                : CATEGORICAL[index % CATEGORICAL.length],
    }));
};

/** Garantit le maximum de parts, quelles que soient les donnees recues. */
export const capSlices = (slices) => {
    if (slices.length <= MAX_SLICES) {
        return slices;
    }

    const rest = slices.slice(MAX_SLICES - 1);

    return [
        ...slices.slice(0, MAX_SLICES - 1),
        {
            label: OTHERS_LABEL,
            value: rest.reduce((sum, slice) => sum + slice.value, 0),
            color: OTHERS_COLOR,
        },
    ];
};

export const tooltipStyle = {
    backgroundColor: colors.raised,
    borderColor: colors.border,
    borderWidth: 1,
    titleColor: colors.soft,
    bodyColor: colors.ink,
    padding: 10,
    displayColors: false,
};

/*
 * Evenements par defaut de Chart.js, sans `click` : les graphiques n'ont
 * aucune action au clic, et l'ecouteur faisait annoncer « cliquable » par NVDA.
 */
export const pointerEvents = ['mousemove', 'mouseout', 'touchstart', 'touchmove'];

export const motion = () =>
    window.matchMedia('(prefers-reduced-motion: reduce)').matches
        ? false
        : { duration: 250 };
