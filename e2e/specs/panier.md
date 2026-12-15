# Plan de test : panier (Mon panier)

## Application Overview

Panier de la marketplace ggdeals (tiroir « Mon panier », reprise du panier visiteur à la connexion, récapitulatif /cart/checkout). Données du seeder E2eSeeder : acheteur acheteur@e2e.test / password ; « Portal E2E » (/games/1, clé 10,00 €, frais 0,50 €, prix officiel 20,00 €) et « Hadès E2E » (/games/2, clé 20,00 €, frais 1,00 €, prix officiel 40,00 €), une clé chacune, vendeur « GGDeals ». Hors périmètre : l'ajout simple par un visiteur (parcours.spec.js), l'API panier, le webhook et les refus de paiement (tests/Feature/CartCheckoutTest.php). Aucun scénario ne clique sur « Payer avec Stripe » : aucune clé n'est réservée ni vendue. Les scénarios n'écrivent que des lignes de panier (session visiteur ou panier du compte) ; les scénarios 1.1 et 1.2 terminent en vidant le panier.

Isolation : 1.2 et 1.3 partagent le panier du même acheteur (acheteur@e2e.test), conservé en base d'un test à l'autre. Si 1.2 échoue avant son nettoyage, Hadès E2E reste dans ce panier : 1.3 commence donc par le vider si besoin.

Données manquantes : le seeder n'a ni offre indisponible, ni clé en promotion. Le cas « Cette offre n’est plus disponible » n'est pas planifié : il faudrait un troisième jeu dédié, pour ne pas retirer de la vente les clés des autres tests.

## Test Scenarios

### 1. Panier

**Seed:** `e2e/tests/seed.spec.js`

#### 1.1. Le tiroir recalcule le total à l'ajout, au retrait et affiche le panier vide

**File:** `e2e/tests/panier-tiroir.spec.js`

**Steps:**
  1. Visiteur (état vierge). Aller sur http://127.0.0.1:8100/games/1 et cliquer sur le bouton « Panier » de l'en-tête.
    - expect: Le dialogue « Mon panier » indique « 0 clés », « Ton panier est vide », « Ajoute une clé depuis les offres d’un jeu. » et un lien « Voir les jeux » vers /games
    - expect: Aucun récapitulatif ni bouton « Vider le panier » n'est affiché
  2. Cliquer sur « Fermer », puis sur le bouton « Ajouter » (exact) de la ligne d'offre de Portal E2E.
    - expect: Le tiroir s'ouvre automatiquement : « 1 clé », lien « Portal E2E », « Vendu par GGDeals », « 10,00 € »
    - expect: Sous-total des offres 10,00 €, Frais de service 0,50 €, Total à payer 10,50 €
    - expect: Le lien principal s'intitule « Se connecter pour continuer » (href /cart/checkout) et un lien « Créer un compte » est présent
  3. Aller sur http://127.0.0.1:8100/games/2 (le panier est conservé côté serveur) et cliquer sur « Ajouter » (exact).
    - expect: « 2 clés », Sous-total des offres 30,00 €, Frais de service 1,50 €, Total à payer 31,50 €, badge du bouton Panier à 2
  4. Cliquer sur « Retirer Portal E2E du panier ».
    - expect: Il reste « 1 clé » (Hadès E2E), Sous-total 20,00 €, Frais 1,00 €, Total à payer 21,00 €
    - expect: Portal E2E n'est plus listé
  5. Cliquer sur « Vider le panier ».
    - expect: Retour à « 0 clés » et « Ton panier est vide »
    - expect: Le badge du bouton Panier affiche 0

#### 1.2. Le panier visiteur est transféré à la connexion et le récapitulatif reste verrouillé sans la renonciation

**File:** `e2e/tests/panier-checkout.spec.js`

**Steps:**
  1. Visiteur : ajouter Hadès E2E (http://127.0.0.1:8100/games/2, bouton « Ajouter » exact), puis dans le tiroir cliquer sur « Se connecter pour continuer ».
    - expect: Redirection vers /login avec le message « Connecte-toi pour continuer vers le paiement. »
  2. Se connecter avec acheteur@e2e.test / password (champs « Adresse e-mail » et « Mot de passe » (exact), bouton « Se connecter »).
    - expect: URL /cart/checkout, titre de l'onglet « Choisir quoi faire du panier invité - ggdeals »
    - expect: Titre principal (h1) « Que faire de ton panier hors connexion ? »
    - expect: Boutons « Vider le panier hors connexion » (« Supprimer ses 1 offre et garder le panier de ton compte. ») et « Transférer le panier hors connexion » ; lien « Annuler et revenir aux jeux »
  3. Cliquer sur « Transférer le panier hors connexion ».
    - expect: Titre principal (h1) « Confirmer le panier » (onglet « Récapitulatif de commande - ggdeals ») avec Hadès E2E, « Launcher : Steam · Vendu par GGDeals », 20,00 €
    - expect: Sous-total 20,00 €, Économie sur le prix officiel −20,00 €, Frais de service 1,00 €, Total à payer 21,00 €
    - expect: Texte « Aucune commande ne sera créée avant la confirmation du paiement par Stripe. »
    - expect: Le bouton « Payer avec Stripe » est désactivé (`aria-disabled="true"`, sans attribut `disabled` : il reste focusable) et le texte « Coche la case ci-dessus pour activer le paiement. » est affiché
  4. Cocher la case « Je demande la livraison immédiate de mes clés et je renonce à mon droit de rétractation de 14 jours. La garantie ggdeals reste valable. » puis la décocher. NE PAS cliquer sur « Payer avec Stripe ».
    - expect: Le bouton « Payer avec Stripe » devient actif une fois la case cochée, et se désactive à nouveau quand elle est décochée
  5. Ouvrir le tiroir « Mon panier » (bouton Panier), vérifier le contenu, puis cliquer sur « Vider le panier » (nettoyage obligatoire du panier du compte).
    - expect: Le tiroir affiche Hadès E2E, Total à payer 21,00 € et le lien « Continuer vers le paiement » (et non « Se connecter pour continuer »)
    - expect: Après « Vider le panier » : le tiroir se ferme, redirection vers /games avec l'alerte « Ton panier est vide. »

#### 1.3. Cas limite : un acheteur connecté avec un panier vide est renvoyé au catalogue

**File:** `e2e/tests/panier-vide.spec.js`

**Steps:**
  1. Se connecter avec acheteur@e2e.test / password sans rien ajouter en visiteur : arrivée sur /profile. Ouvrir le tiroir depuis http://127.0.0.1:8100/games et, s'il contient un jeu, cliquer sur « Vider le panier » et attendre « Ton panier est vide ». Puis aller sur http://127.0.0.1:8100/cart/checkout.
    - expect: Redirection vers http://127.0.0.1:8100/games (Catalogue des jeux)
    - expect: Une alerte « Ton panier est vide. » est visible
    - expect: Aucune page « Confirmer le panier » ni bouton « Payer avec Stripe »
  2. Ouvrir le tiroir « Mon panier » depuis le catalogue.
    - expect: « 0 clés », « Ton panier est vide » et le lien « Voir les jeux »
