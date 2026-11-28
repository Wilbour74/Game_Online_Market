// Guides d'activation, un par launcher (valeurs de App\Enums\Launcher).
// Source unique : activationGuides.json, lu aussi par les tests. La page
// /activation/{launcher} et le détail d'une commande passent par ce module.
// `copyKey` marque l'étape où l'on colle la clé : c'est là que la clé à copier
// est proposée.
// Les libellés des menus peuvent évoluer avec les versions des launchers : les
// étapes restent générales quand le nom exact n'est pas assuré.

import data from './activationGuides.json';

export const activationWarning = data.warning;

export const activationGuides = data.guides;

export const guideFor = (launcher) => activationGuides[launcher] ?? null;
