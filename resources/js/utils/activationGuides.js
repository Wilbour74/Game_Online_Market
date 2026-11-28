// Guides d'activation, un par launcher (valeurs de App\Enums\Launcher).
// Source unique : la page /activation/{launcher} et le détail d'une commande
// lisent ce fichier. `copyKey` marque l'étape où l'on colle la clé : c'est là
// que la clé à copier est proposée.
// Les libellés des menus peuvent évoluer avec les versions des launchers : les
// étapes restent générales quand le nom exact n'est pas assuré.

export const activationWarning =
    'Ne partage jamais ta clé ni tes identifiants en dehors de ggdeals. Aucun support, vendeur ou site ne te demandera ton mot de passe pour activer une clé.';

export const activationGuides = {
    steam: {
        steps: [
            {
                title: 'Ouvre Steam',
                text: 'Lance l’application Steam sur ton PC et connecte-toi à ton compte Steam.',
            },
            {
                title: 'Lance l’activation',
                text: 'Dans le menu « Jeux » en haut de la fenêtre, choisis « Activer un produit sur Steam ».',
            },
            {
                title: 'Suis les fenêtres',
                text: 'Clique sur « Suivant » et accepte l’accord d’abonnement Steam.',
            },
            {
                title: 'Colle ta clé',
                text: 'Colle la clé dans le champ du code produit, puis valide.',
                copyKey: true,
            },
            {
                title: 'Installe le jeu',
                text: 'Le jeu apparaît dans ta bibliothèque Steam : tu peux l’installer.',
            },
        ],
    },
    epic: {
        steps: [
            {
                title: 'Ouvre Epic Games',
                text: 'Lance le launcher Epic Games sur ton PC et connecte-toi à ton compte Epic.',
            },
            {
                title: 'Ouvre le menu de ton compte',
                text: 'Clique sur ton nom ou ton avatar, puis cherche l’option pour utiliser un code.',
            },
            {
                title: 'Colle ta clé',
                text: 'Colle la clé dans le champ prévu, puis valide.',
                copyKey: true,
            },
            {
                title: 'Installe le jeu',
                text: 'Le jeu est ajouté à ta bibliothèque Epic Games : tu peux l’installer.',
            },
        ],
    },
    gog: {
        steps: [
            {
                title: 'Connecte-toi à GOG',
                text: 'Ouvre GOG Galaxy, ou le site de GOG, et connecte-toi à ton compte GOG.',
            },
            {
                title: 'Cherche l’option d’utilisation d’un code',
                text: 'Dans le menu de ton compte, choisis l’option pour utiliser un code.',
            },
            {
                title: 'Colle ta clé',
                text: 'Colle la clé dans le champ prévu, puis valide.',
                copyKey: true,
            },
            {
                title: 'Télécharge le jeu',
                text: 'Le jeu est ajouté à ta bibliothèque GOG : tu peux le télécharger et l’installer.',
            },
        ],
    },
    ea: {
        steps: [
            {
                title: 'Ouvre l’EA app',
                text: 'Lance l’EA app sur ton PC et connecte-toi à ton compte EA.',
            },
            {
                title: 'Ouvre le menu de ton compte',
                text: 'Clique sur ton profil, puis cherche l’option pour utiliser un code produit.',
            },
            {
                title: 'Colle ta clé',
                text: 'Colle la clé dans le champ prévu, puis valide.',
                copyKey: true,
            },
            {
                title: 'Installe le jeu',
                text: 'Le jeu est ajouté à ta bibliothèque dans l’EA app : tu peux l’installer.',
            },
        ],
    },
    ubisoft: {
        steps: [
            {
                title: 'Ouvre Ubisoft Connect',
                text: 'Lance Ubisoft Connect sur ton PC et connecte-toi à ton compte Ubisoft.',
            },
            {
                title: 'Ouvre le menu',
                text: 'Ouvre le menu principal, puis cherche l’option pour activer une clé produit.',
            },
            {
                title: 'Colle ta clé',
                text: 'Colle la clé dans le champ prévu, puis valide.',
                copyKey: true,
            },
            {
                title: 'Installe le jeu',
                text: 'Le jeu est ajouté à ta bibliothèque Ubisoft Connect : tu peux l’installer.',
            },
        ],
    },
};

export const guideFor = (launcher) => activationGuides[launcher] ?? null;
