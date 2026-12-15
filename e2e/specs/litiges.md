# Plan de test : litiges (contestation par le vendeur, arbitrage par l'admin)

## Application Overview

Comptes vendeur@e2e.test, admin@e2e.test et client@e2e.test, tous avec le mot de passe « password » ; un changement de compte passe par un contexte vierge (ou context.clearCookies()). Données du seeder : deux signalements du client sur « Celeste E2E », motif « Clé invalide », description « Le code est refusé par Steam. », 31,50 € remboursables. (a) Commande #2, clé E2E-CLE-LITIGE-VENDEUR, statut « Ouvert » : le vendeur doit répondre (consommée par le scénario 1.1). (b) Commande #3, clé E2E-CLE-LITIGE-ADMIN, statut « Réponse du vendeur » avec le message du vendeur « La clé fonctionnait avant la vente. » : à l'admin de trancher (consommée par le scénario 1.2 ; le signalement porte l'id 2, celui de #2 l'id 1 sur une base neuve). AUCUN scénario ne clique sur « Rembourser » : Stripe n'est pas configuré (observé : bandeau « Stripe n’est pas configuré sur cet environnement : le remboursement est indisponible pour l’instant. Tu peux remplacer la clé ou contester. » côté vendeur, et « …un litige ne passe jamais à « Remboursé » sans remboursement réel. » côté admin). AUCUN scénario ne clique non plus sur « Remplacer la clé » (côté vendeur) ni sur « Demander un remplacement » : le remplacement consommerait la clé vendeur à 30,00 € de Celeste E2E, dont d'autres plans dépendent. REJEU : 1.1 et 1.2 ne sont PAS rejouables sur la même base (le statut change : après contestation le vendeur n'a plus de bouton ; après rejet le litige passe dans « Traités »). Lors d'une relance Playwright en CI, ils échoueront sur l'absence du bouton : à signaler ou à protéger par une reconnexion à une base fraîche. Isolation : 1.1 ne touche que le litige de la commande #2, 1.2 que celui de la commande #3 (cibler la carte par « Commande #3 »). Quand 1.1 a tourné, la file admin « À trancher » contient les deux litiges ; sinon seulement #3 : ne pas asserter le nombre de cartes. Après connexion, vendeur et client arrivent sur /profile et l'admin sur /admin (observé). Libellés en double : « Rembourser l’acheteur de Celeste E2E », « Demander un remplacement pour Celeste E2E » et « Rejeter le signalement de Celeste E2E » existent une fois par carte (utiliser la carte ciblée) ; « Rejeter le signalement » est aussi le bouton du dialogue : cibler `getByRole('dialog')`. Les messages de succès sont en role=status (le bandeau Stripe l'est aussi : filtrer par texte), les erreurs en role=alert. Hors périmètre : règles serveur (DisputeTest, KeyReportTest).

## Test Scenarios

### 1. Litiges

**Seed:** `e2e/tests/seed.spec.js`

#### 1.1. Le vendeur conteste le signalement ouvert de la commande #2 [NON REJOUABLE]

**File:** `e2e/tests/litiges.spec.js`

**Steps:**
  1. Se connecter avec vendeur@e2e.test / password, cliquer sur le lien « Litiges » du menu (nom suivi d'un compteur variable : cibler /Litiges/) « Espace personnel » (ou aller sur http://127.0.0.1:8100/seller/disputes).
    - expect: Titre d'onglet « Litiges - ggdeals », h1 « Litiges », « Les signalements sur tes clés. Tu as 72 h pour répondre, sinon l’acheteur est remboursé. »
    - expect: Bandeau Stripe non configuré
    - expect: Carte « Celeste E2E » « Steam · Vendu par VendeurE2E · Commande #2 », statut « Ouvert », Motif « Clé invalide », « Échéance des 72 h », Montant remboursable 31,50 €, description « Le code est refusé par Steam. », « Historique (1) »
    - expect: Trois boutons : « Remplacer la clé de Celeste E2E », « Rembourser l’acheteur de Celeste E2E », « Contester le signalement de Celeste E2E » ; la carte de la commande #3 (statut « Réponse du vendeur ») n'a aucun bouton d'action
  2. Sur la carte de la commande #2, cliquer sur « Contester le signalement de Celeste E2E » puis, dans le dialogue « Contester le signalement », cliquer sur « Envoyer ma contestation » sans rien saisir.
    - expect: Le dialogue (« Celeste E2E : explique ton point de vue. Un administrateur tranche, avec l’acheteur et toi dans l’historique. ») reste ouvert
    - expect: Erreur (role=alert) « Explique pourquoi tu contestes ce signalement. »
  3. Saisir « Le code fonctionnait lors de la vente. » dans « Ton message » puis cliquer sur « Envoyer ma contestation ».
    - expect: Alerte (role=status) « Ta contestation est envoyée : un administrateur tranche. »
    - expect: La carte de la commande #2 passe à « Réponse du vendeur », « Historique (2) », et ses trois boutons disparaissent

#### 1.2. L'admin rejette le signalement contesté de la commande #3, le client lit le motif [NON REJOUABLE]

**File:** `e2e/tests/litiges.spec.js`

**Steps:**
  1. Se connecter avec admin@e2e.test / password (arrivée sur /admin) puis aller sur http://127.0.0.1:8100/admin/disputes.
    - expect: Titre d'onglet « Litiges - ggdeals », h1 « Litiges », « Les signalements contestés par le vendeur, échus sans réponse, ou sur le stock ggdeals. », bandeau Stripe non configuré
    - expect: Onglets « À trancher » et « Traités » (/admin/disputes?vue=traites)
    - expect: Carte « Contesté par le vendeur » « Celeste E2E » « Commande #3 » avec « Historique (2) » et trois boutons : « Rembourser l’acheteur de Celeste E2E », « Demander un remplacement pour Celeste E2E », « Rejeter le signalement de Celeste E2E » (ne cliquer ni sur Rembourser ni sur Demander un remplacement)
  2. Sur la carte de la commande #3, cliquer sur « Rejeter le signalement de Celeste E2E » puis sur « Rejeter le signalement » du dialogue sans motif.
    - expect: Dialogue « Rejeter le signalement » (« Celeste E2E : le motif est lu par l’acheteur et par le vendeur. ») reste ouvert
    - expect: Erreur (role=alert) « Indique le motif du rejet : l’acheteur et le vendeur le liront. »
  3. Saisir « Le code a été activé avant le signalement. » dans « Motif du rejet » et cliquer sur « Rejeter le signalement ».
    - expect: Alerte (role=status) « Signalement rejeté. »
    - expect: La carte de la commande #3 disparaît de « À trancher »
  4. Cliquer sur l'onglet « Traités » (/admin/disputes?vue=traites).
    - expect: Une carte « Commande #3 » avec le statut « Rejeté », « Traité le … », « Montant remboursable 31,50 € » et « Historique (3) »
  5. Vider les cookies, se connecter avec client@e2e.test / password, aller sur http://127.0.0.1:8100/profile/reports et ouvrir le suivi de la ligne au statut « Rejeté ».
    - expect: Titre d'onglet « Signalement : Celeste E2E - ggdeals », statut « Rejeté », « Traité le … », « Commande #3 »
    - expect: Historique dans l'ordre : « Toi » (« Le code est refusé par Steam. »), « Le vendeur » (« La clé fonctionnait avant la vente. »), « ggdeals » (« Signalement rejeté : Le code a été activé avant le signalement. »)
