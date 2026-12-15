# Plan de test : pages d'information (garantie, CGV, guides d'activation)

## Application Overview

Pages statiques publiques, en lecture seule, sans compte ni donnée du seeder. Launchers (app/Enums/Launcher.php) : steam, epic, gog, ea, ubisoft (libellés Steam, Epic Games, GOG, EA app, Ubisoft Connect). Hors périmètre : contenu détaillé des textes (tests/Feature/TermsPageTest.php, ActivationGuideTest.php). Libellés en double : sur /activation/{launcher}, les noms de launchers sont des liens de sélection dans la zone principale (cibler `getByRole('main').getByRole('link', { name: 'Epic Games' })`) ; « Garantie ggdeals » et « CGV » existent aussi dans le pied de page (« Pied de page »).

## Test Scenarios

### 1. Pages d'information

**Seed:** `e2e/tests/seed.spec.js`

#### 1.1. Les guides d'activation changent de launcher et un launcher inconnu donne une 404

**File:** `e2e/tests/pages-information.spec.js`

**Steps:**
  1. Visiteur. Aller sur http://127.0.0.1:8100/activation/steam.
    - expect: Titre d'onglet « Activer une clé sur Steam - ggdeals », h1 « Activer une clé sur Steam »
    - expect: Liens de launchers : Steam, Epic Games, GOG, EA app, Ubisoft Connect
    - expect: Cinq étapes, de « Étape 1 : Ouvre Steam » à « Étape 5 : Installe le jeu »
    - expect: Lien « Retour au catalogue »
  2. Dans la zone principale, cliquer sur le lien « Epic Games ».
    - expect: URL http://127.0.0.1:8100/activation/epic, titre d'onglet « Activer une clé sur Epic Games - ggdeals »
  3. Aller sur http://127.0.0.1:8100/activation/xyz.
    - expect: Statut 404, titre d'onglet « Page introuvable - ggdeals », h1 « Page introuvable »

#### 1.2. Les pages Garantie et CGV sont accessibles depuis le pied de page

**File:** `e2e/tests/pages-information.spec.js`

**Steps:**
  1. Aller sur http://127.0.0.1:8100/ puis cliquer sur le lien « Garantie ggdeals » du pied de page (navigation « Pied de page »).
    - expect: URL /garantie, titre d'onglet « Garantie ggdeals - ggdeals », h1 « La garantie ggdeals »
    - expect: Titres h2 : « Ce qui est couvert », « Ce qui n’est pas couvert », « Les délais », « Comment signaler une clé »
    - expect: Liens « Se connecter » (/login) et « Guides d’activation » (/activation/steam) dans la zone principale
  2. Cliquer sur le lien « CGV » du pied de page.
    - expect: URL /cgv, titre d'onglet « Conditions générales de vente - ggdeals », h1 « Conditions générales de vente »
    - expect: Titres h2 « Sommaire », « 1. Objet et éditeur », « 2. Le rôle de ggdeals », « 3. Ton compte », « 4. Prix et frais de service », « 5. Commande et paiement », « 6. Livraison des clés »… jusqu'à « 15. Droit applicable et modifications »
