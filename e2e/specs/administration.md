# Plan de test : administration (tableau de bord, utilisateurs, commandes, offres)

## Application Overview

Compte admin@e2e.test / password. Après connexion l'admin arrive sur /admin (observé). Menu « Espace personnel » : « Tableau de bord » (/admin), « Utilisateurs » (/admin/users), « Commandes » (/admin/orders), « Offres » (/admin/keys), « Litiges (n) » (/admin/disputes ; compteur variable, cibler par /Litiges/). Données du seeder : 6 comptes (Test Admin, Test Acheteur, Test Client, Test Vendeur, Test Suspendu déjà suspendu, Test Candidat avec demande vendeur en attente), 3 commandes payées de 31,50 € (acheteur « Test Client »), 7 offres (3 clés « Celeste E2E » vendues par « Test Vendeur » à 30,00 €, 1 Celeste disponible à 30,00 €, Hadès E2E 20,00 € et Portal E2E 10,00 € vendus par « ggdeals »). Les compteurs du tableau de bord (utilisateurs, vendeurs, clés disponibles, etc.) varient selon les autres tests (inscriptions, suspensions, clés du vendeur) : ils ne sont JAMAIS figés, seuls les libellés le sont. Hors périmètre : règles serveur (AdminDashboardTest, AdminManagementTest, SuspensionTest) et litiges (litiges.md). Ne jamais cliquer sur « Retirer » des offres du seeder (Portal, Hadès et la clé Celeste à 30,00 € servent à d'autres plans) ; aucun clic sur le lien « Ouvrir la pièce d'identité » (le document de candidat@e2e.test n'existe pas sur le disque). Données personnelles du dossier de candidat@e2e.test (pseudo, nom, date de naissance) générées au hasard par la factory : ne pas les asserter ; seuls sont stables le type « Particulier », l'adresse « 12 rue des Lilas, 75011 Paris », le téléphone « 0612345678 » et l'IBAN masqué « FR14 •••• •••• 2606 ». ISOLATION ET REJEU : 1.2 CONSOMME la demande de candidat@e2e.test (elle passe à « Vendeur ») : non rejouable sur la même base, au rejeu le bouton « Approuver » n'existe plus (et la page ne montre plus « Demandes vendeur en attente : 1 »). 1.3 crée son propre compte par /register (adresse unique `susp-${Date.now()}@e2e.test`, mot de passe « Explo-Pass-2026! ») puis le suspend : jamais un compte du seeder ; il peut rester en base. NOTE TECHNIQUE : la suspension et la connexion de ce compte se font dans deux contextes de navigateur distincts (inscription puis déconnexion/cookies vierges, ensuite connexion admin, ensuite tentative de connexion du compte suspendu) ; pendant l'exploration, ouvrir un second contexte par l'outil MCP a fait tomber le navigateur (« MCP backend is not initialized ») : utiliser plutôt clearCookies() sur un seul contexte, ou les contextes de Playwright Test. Les messages de succès sont en role=status (un bandeau « Demandes vendeur en attente : 1 » est aussi un role=status : filtrer par texte), les erreurs de dialogue en role=alert. Libellés en double : sur /admin/users, chaque ligne a ses boutons (« Approuver », « Refuser », « Changer le rôle », « Suspendre ») : cibler la ligne par l'adresse e-mail, `getByRole('listitem').filter({ hasText: 'candidat@e2e.test' })` ; dans les dialogues, « Approuver », « Refuser » et « Suspendre » existent aussi comme boutons de confirmation : utiliser `getByRole('dialog')` et `exact: true` (le dialogue de refus contient « Refuser »). « Rechercher » est à la fois le libellé du champ « Rechercher un utilisateur »/« Rechercher une offre » et le bouton : utiliser `getByRole('button', { name: 'Rechercher', exact: true })`.

## Test Scenarios

### 1. Administration

**Seed:** `e2e/tests/seed.spec.js`

#### 1.1. L'admin consulte le tableau de bord, les commandes et les offres sans rien modifier

**File:** `e2e/tests/administration.spec.js`

**Steps:**
  1. Se connecter avec admin@e2e.test / password (http://127.0.0.1:8100/login).
    - expect: Arrivée sur http://127.0.0.1:8100/admin, titre d'onglet « Administration - ggdeals », h1 « Tableau de bord »
  2. Lire le tableau de bord.
    - expect: Boutons de période « 7 jours », « 30 jours », « 90 jours »
    - expect: Indicateurs (libellés fixes, valeurs non figées) : « Volume de ventes », « Frais de service encaissés », « Commandes », « Utilisateurs », « Vendeurs », « Clés disponibles », « Clés vendues »
    - expect: Blocs « Volume de ventes par jour », « Commandes par statut » (Payée, En attente de paiement, Expirée), « Ventes par genre », « Top 5 des vendeurs », « Top 5 des jeux » avec « Celeste E2E » en première ligne
  3. Cliquer sur le lien « Commandes » du menu.
    - expect: URL /admin/orders, titre d'onglet « Commandes - ggdeals », h1 « Toutes les commandes »
    - expect: Tableau Numéro, Acheteur, Passée le, Payée le, Articles, Total, Statut avec « #3 », « #2 », « #1 », acheteur « Test Client », « 31,50 », « Payée »
  4. Choisir « Expirée » dans « Filtrer par statut ».
    - expect: L'URL devient /admin/orders?status=expired
    - expect: Texte « Aucune commande » et « Aucune commande ne correspond à ce statut. »
  5. Cliquer sur le lien « Offres » du menu, saisir « Portal » dans « Rechercher une offre » et cliquer sur le bouton « Rechercher » (exact).
    - expect: URL /admin/keys?search=Portal, titre d'onglet « Offres - ggdeals » (la liste complète porte, à l'arrivée, le titre générique « ggdeals » pendant le chargement : attendre le h1 « Offres »)
    - expect: Une seule ligne : « Portal E2E », vendeur « ggdeals », « Steam », « 10,00 € », « Disponible », bouton « Retirer Portal E2E » (NE PAS cliquer)
    - expect: Un bouton « Effacer » apparaît
  6. Remplacer la recherche par « zzzz » et cliquer sur « Rechercher ».
    - expect: Texte « Aucune offre » et « Aucune offre ne correspond à la recherche. »

#### 1.2. L'admin approuve la demande vendeur de candidat@e2e.test [NON REJOUABLE]

**File:** `e2e/tests/administration.spec.js`

**Steps:**
  1. Se connecter en admin puis cliquer sur « Utilisateurs » (http://127.0.0.1:8100/admin/users).
    - expect: Titre d'onglet « Utilisateurs - ggdeals », h1 « Utilisateurs », bandeau « Demandes vendeur en attente : 1 », champ « Rechercher un utilisateur »
    - expect: Le nombre de lignes varie (comptes créés par les autres tests, liste paginée) : ne pas l'asserter. « Test Candidat » (candidat@e2e.test) a les pastilles « Acheteur » et « Demande en attente » et les boutons « Approuver », « Refuser », « Changer le rôle », « Suspendre » ; « Test Suspendu » porte « Suspendu » et les boutons « Changer le rôle » et « Réactiver » ; les lignes Test Admin n'ont aucun bouton
  2. Saisir « candidat@e2e.test » dans « Rechercher un utilisateur », cliquer sur « Rechercher » (exact) puis, sur la ligne trouvée, déplier « Voir le dossier vendeur » (NE PAS ouvrir la pièce d'identité).
    - expect: Type de compte « Particulier », Adresse « 12 rue des Lilas, 75011 Paris », Téléphone « 0612345678 », IBAN « FR14 •••• •••• 2606 » ; Pseudo public, Nom et prénom, Date de naissance existent mais sont aléatoires (ne pas asserter la valeur)
    - expect: Un lien « Ouvrir la pièce d'identité (nouvel onglet) » vers /admin/users/{id}/identity-document (ne pas le suivre : le fichier n'existe pas)
  3. Cliquer sur « Refuser », puis sur « Refuser » (exact) dans le dialogue « Refuser la demande vendeur ? » sans motif.
    - expect: Le dialogue (« La demande de Test Candidat sera refusée. », champ « Motif du refus (affiché au demandeur) ») reste ouvert
    - expect: Erreur (role=alert) « Indique le motif du refus : le demandeur le verra. »
  4. Cliquer sur « Annuler », puis sur « Approuver » de la ligne et confirmer par « Approuver » dans le dialogue « Approuver la demande vendeur ? » (« Test Candidat obtiendra le rôle vendeur. »).
    - expect: Alerte (role=status) « Demande approuvée. »
    - expect: La ligne de candidat@e2e.test affiche « Vendeur » (plus « Acheteur » ni « Demande en attente ») et seulement les boutons « Changer le rôle » et « Suspendre »
  5. Cliquer sur « Changer le rôle » d'une ligne puis sur « Annuler » (aucune modification).
    - expect: Dialogue « Changer le rôle » (« Retirer le rôle vendeur n'efface pas ses clés. ») avec la liste « Nouveau rôle » : Acheteur, Vendeur, Administrateur, boutons « Annuler » et « Confirmer le rôle »

#### 1.3. L'admin suspend un compte créé par le test, qui ne peut plus se connecter

**File:** `e2e/tests/administration.spec.js`

**Steps:**
  1. Créer un compte par http://127.0.0.1:8100/register (adresse unique en @e2e.test), arriver sur /profile puis vider les cookies (ou utiliser un contexte vierge pour l'admin).
    - expect: Arrivée sur /profile après l'inscription
  2. Se connecter en admin, aller sur /admin/users, saisir l'adresse du compte dans « Rechercher un utilisateur » et cliquer sur « Rechercher » (exact).
    - expect: URL /admin/users?search=… et une seule ligne utilisateur du compte (« Acheteur », boutons « Changer le rôle » et « Suspendre »)
  3. Cliquer sur « Suspendre » puis confirmer par « Suspendre » (exact) dans le dialogue « Suspendre ce compte ? ».
    - expect: Texte du dialogue « … sera déconnecté et ne pourra plus se connecter. »
    - expect: Alerte (role=status) « Compte suspendu. » et la ligne affiche la pastille « Suspendu » avec les boutons « Changer le rôle » et « Réactiver »
  4. Vider les cookies, aller sur http://127.0.0.1:8100/login et se connecter avec le compte suspendu.
    - expect: Connexion refusée : la page reste /login, le champ #email est marqué aria-invalid="true" et une erreur (role=alert) « Ce compte est suspendu. » est affichée
