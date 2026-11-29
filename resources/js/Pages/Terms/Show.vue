<script setup>
import PublicNavbar from '@/Components/Catalog/PublicNavbar.vue';
import SiteFooter from '@/Components/Catalog/SiteFooter.vue';
import { Head, Link } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps({
    version_date: { type: String, required: true },
    service_fee_percent: { type: Number, required: true },
    guarantee_days: { type: Number, required: true },
    respond_within_hours: { type: Number, required: true },
    reservation_minutes: { type: Number, required: true },
    retention_months: { type: Number, required: true },
});

const versionLabel = computed(() =>
    new Intl.DateTimeFormat('fr-FR', { dateStyle: 'long' }).format(new Date(`${props.version_date}T12:00:00`)),
);

const fee = computed(() =>
    new Intl.NumberFormat('fr-FR', { maximumFractionDigits: 2 }).format(props.service_fee_percent),
);

// Chaque article : un titre, des paragraphes. Les liens internes sont rendus
// à part (garantie, activation) pour rester des liens Inertia.
const articles = computed(() => [
    {
        id: 'objet',
        title: 'Objet et éditeur',
        paragraphs: [
            'Ces conditions générales de vente (CGV) encadrent l’utilisation de ggdeals : l’achat et la vente de clés d’activation de jeux vidéo entre utilisateurs.',
            'ggdeals est un projet pédagogique réalisé à l’ESGI. Le site est une démonstration : aucune vente réelle n’a lieu, les paiements se font en mode test et les codes de clés sont fictifs. Ils n’activent aucun jeu.',
        ],
    },
    {
        id: 'role',
        title: 'Le rôle de ggdeals',
        paragraphs: [
            'ggdeals est une place de marché. Chaque offre est proposée par un vendeur : un particulier, un professionnel, ou ggdeals lui-même pour son propre stock. Le vendeur est indiqué sur chaque offre.',
            'La vente est conclue entre l’acheteur et le vendeur. ggdeals met en relation, encaisse le paiement, livre la clé et traite les litiges.',
            'Les coordonnées des vendeurs professionnels sont affichées dans l’encart « Qui vend ? » de la fiche du jeu. Quand tu achètes à un particulier, les règles du Code de la consommation entre un professionnel et un consommateur ne s’appliquent pas à cette vente. La garantie ggdeals, elle, s’applique toujours.',
        ],
    },
    {
        id: 'compte',
        title: 'Ton compte',
        paragraphs: [
            'Il faut un compte pour acheter. Tu dois donner des informations exactes et garder ton mot de passe secret. Tu es responsable de ce qui est fait depuis ton compte.',
            'Tu peux fermer ton compte à tout moment depuis ton profil. Tes données personnelles sont alors effacées ou anonymisées, sauf celles que la loi oblige à garder (voir l’article « Données personnelles »).',
        ],
    },
    {
        id: 'prix',
        title: 'Prix et frais de service',
        paragraphs: [
            'Les prix sont fixés par chaque vendeur et affichés en euros, toutes taxes comprises.',
            `ggdeals ajoute des frais de service de ${fee.value} % du prix payé de chaque clé. Ils sont affichés à part, dans le panier et avant le paiement. Ils servent à financer le paiement sécurisé, la garantie et le traitement des litiges.`,
            'Le prix et les frais retenus sont ceux affichés au moment où tu valides ta commande.',
        ],
    },
    {
        id: 'commande',
        title: 'Commande et paiement',
        paragraphs: [
            `Quand tu passes au paiement, les clés de ton panier te sont réservées pendant ${props.reservation_minutes} minutes. Passé ce délai sans paiement, elles redeviennent disponibles pour les autres acheteurs.`,
            'Le paiement se fait par carte bancaire, via notre prestataire Stripe. ggdeals ne voit ni ne garde jamais ton numéro de carte.',
            'La commande est conclue quand le paiement est confirmé. Tu reçois alors un récapitulatif dans ton compte.',
        ],
    },
    {
        id: 'livraison',
        title: 'Livraison des clés',
        paragraphs: [
            'Les clés sont livrées immédiatement après le paiement : leurs codes s’affichent dans le détail de ta commande, dans ton compte.',
            'Chaque clé indique son launcher (Steam, Epic Games, etc.). Un guide d’activation est disponible pour chacun. Ne partage jamais un code : une clé partagée peut être utilisée par quelqu’un d’autre et n’est plus couverte.',
        ],
        link: { label: 'Guides d’activation', route: 'activation.show', params: { launcher: 'steam' } },
    },
    {
        id: 'retractation',
        title: 'Droit de rétractation',
        paragraphs: [
            'Une clé est un contenu numérique fourni immédiatement. Pour la recevoir tout de suite, tu demandes expressément sa livraison immédiate et tu renonces à ton droit de rétractation de 14 jours (article L221-28, 13°, du Code de la consommation). Tu le confirmes en cochant la case prévue avant de payer.',
            'Ce renoncement ne touche pas la garantie ggdeals : une clé qui ne fonctionne pas reste couverte.',
        ],
    },
    {
        id: 'garantie',
        title: 'Garantie et litiges',
        paragraphs: [
            `Si une clé ne fonctionne pas (déjà utilisée, invalide, mauvais launcher ou mauvaise région, non reçue, révoquée), tu peux la signaler depuis ta commande pendant ${props.guarantee_days} jours après le paiement. Une clé activée avec succès, un changement d’avis ou un jeu incompatible avec ton matériel ne sont pas couverts.`,
            `Le vendeur a ${props.respond_within_hours} heures pour répondre. Il peut remplacer la clé, te rembourser, ou contester ton signalement : un administrateur ggdeals tranche alors. Pour une clé du stock ggdeals, c’est notre équipe qui répond.`,
            `Sans réponse du vendeur dans les ${props.respond_within_hours} heures, tu es remboursé automatiquement.`,
            'Un remboursement couvre le prix payé de la clé et sa part des frais de service. Il est fait sur le moyen de paiement utilisé pour la commande. Le code d’une clé remboursée n’est plus affiché.',
        ],
        link: { label: 'Tout savoir sur la garantie', route: 'warranty' },
    },
    {
        id: 'vendeurs',
        title: 'Vendre sur ggdeals',
        paragraphs: [
            'Pour vendre, il faut être majeur et passer l’inscription vendeur : ton identité (avec une pièce d’identité), tes coordonnées bancaires (IBAN) et, pour un professionnel, ta raison sociale et ton numéro SIREN. Un administrateur valide ta demande avant ta première vente. C’est une obligation du règlement européen sur les services numériques (DSA).',
            'Tu t’engages à ne vendre que des clés obtenues légalement, que tu as le droit de revendre, et à ne vendre chaque clé qu’une seule fois. Tu dois répondre aux signalements dans les délais.',
            `Le montant d’une vente reste bloqué pendant ${props.guarantee_days} jours, le temps de la garantie, et tant qu’un signalement est en cours. Il devient ensuite disponible. Une clé remboursée à l’acheteur sort de tes gains.`,
            'Les acheteurs voient ton pseudo, ou ta raison sociale si tu es professionnel. Ton nom de compte n’est jamais affiché.',
        ],
    },
    {
        id: 'avis',
        title: 'Notes des vendeurs',
        paragraphs: [
            'Après une commande payée, tu peux noter chaque vendeur de la commande, une fois par commande. Une note doit refléter ton expérience réelle. Elle n’est pas possible pour un vendeur dont toutes les clés de la commande t’ont été remboursées.',
        ],
    },
    {
        id: 'interdits',
        title: 'Ce qui est interdit',
        paragraphs: [
            'Il est interdit de vendre des clés volées, achetées avec un moyen de paiement frauduleux ou déjà utilisées, de signaler une clé à tort pour obtenir un remboursement, de contourner la plateforme pour payer, et d’usurper l’identité d’un autre utilisateur ou de ggdeals.',
            'En cas de manquement, ggdeals peut retirer une offre, refuser ou suspendre un compte vendeur, ou suspendre un compte.',
        ],
    },
    {
        id: 'responsabilite',
        title: 'Responsabilité',
        paragraphs: [
            'ggdeals n’édite pas les jeux et ne répond pas de leur contenu ni de leur fonctionnement. Les conditions d’utilisation de chaque launcher s’appliquent à l’activation et au jeu.',
            'Vérifie la configuration requise et la région du jeu avant d’acheter.',
        ],
    },
    {
        id: 'donnees',
        title: 'Données personnelles',
        paragraphs: [
            'ggdeals utilise tes données pour gérer ton compte, tes commandes, la garantie et, si tu vends, la vérification de ton identité. Elles ne sont pas revendues.',
            `À la fermeture d’un compte vendeur professionnel qui a déjà vendu, les données imposées par le DSA (identité, coordonnées, raison sociale, SIREN, pièce d’identité et IBAN) sont gardées ${props.retention_months} mois, puis effacées. Les autres données sont effacées tout de suite.`,
            'Tu peux demander l’accès à tes données, leur correction ou leur effacement depuis ton profil ou en nous écrivant.',
        ],
    },
    {
        id: 'reclamations',
        title: 'Réclamations et médiation',
        paragraphs: [
            'Pour une clé, utilise le signalement depuis ta commande. Pour toute autre réclamation, contacte le support.',
            'Si une réclamation n’aboutit pas, un consommateur peut recourir gratuitement à un médiateur de la consommation. ggdeals étant un projet pédagogique, aucun médiateur n’est encore désigné : il le serait avant toute ouverture commerciale.',
        ],
    },
    {
        id: 'droit',
        title: 'Droit applicable et modifications',
        paragraphs: [
            'Ces CGV sont soumises au droit français.',
            'ggdeals peut modifier ces CGV. La version applicable à une commande est celle en vigueur au moment où tu la passes.',
        ],
    },
]);
</script>

<template>
    <Head title="Conditions générales de vente" />
    <PublicNavbar />

    <main class="gg-theme min-h-screen py-8 sm:py-10">
        <div class="mx-auto max-w-3xl px-4">
            <h1 class="font-gg-display text-2xl font-bold sm:text-3xl" tabindex="-1">
                Conditions générales de vente
            </h1>
            <p class="mt-2 text-sm text-gg-soft">
                Version du {{ versionLabel }}
            </p>

            <p
                role="note"
                class="mt-4 rounded-lg border border-gg-border bg-gg-surface p-4 text-sm text-gg-soft"
            >
                ggdeals est un projet étudiant : aucune vente n’est réelle et les codes de
                clés sont fictifs.
            </p>

            <nav aria-labelledby="sommaire" class="mt-6 rounded-lg border border-gg-border bg-gg-surface p-5">
                <h2 id="sommaire" class="font-gg-display text-lg font-semibold">Sommaire</h2>
                <ol class="mt-3 grid gap-x-6 gap-y-1 text-sm sm:grid-cols-2">
                    <li v-for="(article, index) in articles" :key="article.id">
                        <a :href="`#${article.id}`" class="gg-link inline-flex min-h-11 items-center sm:min-h-0">
                            {{ index + 1 }}. {{ article.title }}
                        </a>
                    </li>
                </ol>
            </nav>

            <section
                v-for="(article, index) in articles"
                :id="article.id"
                :key="article.id"
                :aria-labelledby="`${article.id}-titre`"
                class="mt-8 scroll-mt-24"
            >
                <h2 :id="`${article.id}-titre`" class="font-gg-display text-lg font-semibold">
                    {{ index + 1 }}. {{ article.title }}
                </h2>
                <p
                    v-for="paragraph in article.paragraphs"
                    :key="paragraph"
                    class="mt-3 text-sm leading-relaxed text-gg-soft"
                >
                    {{ paragraph }}
                </p>
                <Link
                    v-if="article.link"
                    :href="route(article.link.route, article.link.params ?? {})"
                    class="gg-link mt-3 inline-block"
                >
                    {{ article.link.label }}
                </Link>
            </section>
        </div>
    </main>

    <SiteFooter />
</template>
