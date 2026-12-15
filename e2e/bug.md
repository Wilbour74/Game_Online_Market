# Bugs relevés pendant la planification des tests

Liste seulement : rien n'est corrigé pendant la planification.

## À corriger

Rien pour le moment.

L'exploration n'a révélé aucun autre bug sur les parties ouvertes : visiteur, acheteur, vendeur et administration. Ce qui n'a pas pu être exploré est dans `specs/a-planifier.md`.

## Environnement, pas un bug de l'application

### L'envoi de la pièce d'identité échoue en local (erreur 500)

- **Reproduction** : demande vendeur, étape 2, joindre un PNG, cliquer sur « Continuer ».
- **Cause** : l'extension PHP `fileinfo` n'est pas activée sur la machine qui lance les tests (`C:\php\php.ini`).

## Déjà corrigés

Corrigés le 15/12/2026.

### Le tiroir « Mon panier » se rouvre tout seul

- **Reproduction** : en visiteur, ajouter un jeu, cliquer sur « Créer un compte » dans le tiroir, puis sur « Retour au site ».
- **Constaté** : le tiroir est de nouveau ouvert sur l'accueil.
- **Attendu** : le tiroir reste fermé.
- **Fichier** : `resources/js/Components/Catalog/CartDrawer.vue`

### Le récapitulatif ne suit pas le panier

- **Reproduction** : acheteur connecté sur `/cart/checkout`, ouvrir le tiroir, cliquer sur « Vider le panier ».
- **Constaté** : la page « Confirmer le panier » reste affichée avec les anciens jeux et l'ancien total.
- **Attendu** : le récapitulatif se met à jour, ou retour au catalogue si le panier est vide.
- **Fichier** : `resources/js/Pages/Cart/Checkout.vue`

### « Supprimer ses 1 offre » (texte, mineur)

- **Reproduction** : en visiteur, ajouter un seul jeu au panier, puis se connecter.
- **Constaté** : sur « Que faire de ton panier hors connexion ? », le bouton indique « Supprimer ses 1 offre et garder le panier de ton compte. »
- **Attendu** : une phrase correcte au singulier, par exemple « Supprimer son offre ».
- **Fichier** : `resources/js/Pages/Cart/Resolve.vue`

### Le tiroir annonce un panier vide pendant son chargement (mineur)

- **Reproduction** : avec un jeu au panier, recharger une page et ouvrir aussitôt le tiroir « Mon panier » (visible surtout sur une connexion lente).
- **Constaté** : « 0 clés » et « Ton panier est vide » s'affichent tant que `/cart/state` n'a pas répondu.
- **Attendu** : un état de chargement, puis le contenu du panier.
- **Fichier** : `resources/js/Components/Catalog/CartDrawer.vue` (l'état `cart.loading` existait mais n'était pas utilisé ici)

### Le tiroir annonce un panier vide quand son chargement échoue (mineur)

- **Reproduction** : avec un jeu au panier, couper le réseau pour `/cart/state`, recharger une page et ouvrir le tiroir « Mon panier ».
- **Constaté** : « 0 clés » et « Ton panier est vide » s'affichent sous le message d'erreur.
- **Attendu** : un contenu annoncé comme indisponible, avec un bouton « Réessayer ».
- **Fichiers** : `resources/js/stores/cart.js`, `resources/js/Components/Catalog/CartDrawer.vue`
