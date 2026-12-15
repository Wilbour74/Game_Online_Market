# Plan de test : commandes et signalements vides, refus d'accès, page 404

## Application Overview

Espace acheteur sans historique et contrôle d'accès par rôle. Hors périmètre : règles serveur (tests/Feature/BuyerOrdersTest.php, RoleAccessTest.php, ErrorPagesTest.php, KeyReportTest.php). Ici, seuls les états vides et les refus d'accès : les commandes payées et les signalements sont dans commande-payee.md. Isolation : le scénario crée son propre compte acheteur par /register (adresse unique `acces-${Date.now()}@e2e.test`, mot de passe « Explo-Pass-2026! ») et n'utilise pas acheteur@e2e.test. Observé : un compte neuf connecté voit 403 sur /admin et /seller/keys (titre d'onglet « Accès refusé - ggdeals »). Un visiteur non connecté est redirigé vers /login (groupe auth). Libellés : le lien « Mon compte » (vers /profile) de la page 403 et « Garantie ggdeals » de la page signalements existent aussi dans le pied de page/menu : cibler `getByRole('main')`. Dans le menu « Espace personnel », « Mes commandes » et « Mes signalements » sont des liens de navigation.

## Test Scenarios

### 1. Commandes et accès

**Seed:** `e2e/tests/seed.spec.js`

#### 1.1. Un acheteur neuf voit ses commandes et signalements vides

**File:** `e2e/tests/commandes-et-acces.spec.js`

**Steps:**
  1. Créer un compte via http://127.0.0.1:8100/register (adresse unique), puis cliquer sur « Mes commandes » dans le menu « Espace personnel ».
    - expect: URL /profile/orders, titre d'onglet « Mes commandes - ggdeals », h1 « Mes commandes »
    - expect: Liste « Filtrer par statut » avec « Tous les statuts » (sélectionné), « Payée », « En attente de paiement », « Expirée »
    - expect: Texte « Aucune commande » et « Tes commandes apparaîtront ici. »
  2. Choisir « Payée » dans « Filtrer par statut ».
    - expect: L'URL contient status=paid, « Aucune commande » reste affiché et le texte devient « Aucune commande ne correspond à ce statut. »
  3. Cliquer sur « Mes signalements » dans le menu.
    - expect: URL /profile/reports, titre d'onglet « Mes signalements - ggdeals », h1 « Mes signalements » et « Les clés que tu as signalées, avec la réponse du vendeur. »
    - expect: Texte « Aucun signalement » et « Si une clé ne marche pas, signale-la depuis ta commande, dans le délai de garantie. »
    - expect: Liens « Voir mes commandes » (/profile/orders) et « Garantie ggdeals » (/garantie) dans la zone principale
  4. Cliquer sur « Voir mes commandes ».
    - expect: Retour sur /profile/orders avec « Aucune commande »

#### 1.2. Un acheteur est refusé sur /admin et /seller/keys, un visiteur est renvoyé vers la connexion

**File:** `e2e/tests/commandes-et-acces.spec.js`

**Steps:**
  1. Visiteur non connecté : aller sur http://127.0.0.1:8100/admin puis sur http://127.0.0.1:8100/seller/keys.
    - expect: Chaque fois redirection vers http://127.0.0.1:8100/login
  2. Dans un nouveau contexte (session vierge), créer un compte acheteur via /register, puis aller sur http://127.0.0.1:8100/admin.
    - expect: Inscription : arrivée sur /profile. Sans nouveau contexte, l'inscription renverrait vers /seller/keys, visitée à l'étape 1
    - expect: Sur /admin : statut 403, titre d'onglet « Accès refusé - ggdeals », texte « Erreur 403 », h1 « Accès refusé », « Ton compte n'a pas accès à cette page. »
    - expect: Liens « Retour à l'accueil » (/) et « Mon compte » (/profile)
  3. Aller sur http://127.0.0.1:8100/seller/keys.
    - expect: Même page 403 « Accès refusé » (titre d'onglet « Accès refusé - ggdeals »)
  4. Cliquer sur « Mon compte ».
    - expect: Arrivée sur /profile (titre « Mon profil - ggdeals »)

#### 1.3. Une adresse inexistante affiche la page 404

**File:** `e2e/tests/commandes-et-acces.spec.js`

**Steps:**
  1. Visiteur. Aller sur http://127.0.0.1:8100/page-inexistante (un jeu inexistant est couvert par catalogue.md).
    - expect: Statut 404, titre d'onglet « Page introuvable - ggdeals »
    - expect: Texte « Erreur 404 », h1 « Page introuvable », « Cette page n'existe pas, ou elle a été déplacée. »
    - expect: Liens « Retour à l'accueil » (/) et « Se connecter » (/login)
  2. Cliquer sur « Retour à l'accueil ».
    - expect: Arrivée sur http://127.0.0.1:8100/ (titre « Clés de jeux garanties - ggdeals »)
