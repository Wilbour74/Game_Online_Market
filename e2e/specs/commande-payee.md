# Plan de test : commande payée côté acheteur (liste, détail, clé révélée, signalement)

## Application Overview

Compte client@e2e.test / password (acheteur de 3 commandes payées de 31,50 € dont 1,50 € de frais, jeu « Celeste E2E », vendeur affiché « VendeurE2E »). Mapping observé : commande #1 = clé E2E-CLE-SANS-LITIGE (clé id 4, aucun signalement) ; #2 = E2E-CLE-LITIGE-VENDEUR et #3 = E2E-CLE-LITIGE-ADMIN, déjà signalées, réservées à litiges.md (ici elles ne sont QUE lues, jamais modifiées). DONNÉE CONSOMMÉE : le scénario 1.3 signale la clé de la commande #1 (E2E-CLE-SANS-LITIGE) ; une clé ne se signale qu'une fois. Ce scénario n'est donc pas rejouable sur la même base : lors d'un second passage (relance Playwright en CI), la page /profile/orders/1/keys/4/report redirige vers /profile/reports/{id} avec le message « Cette clé a déjà été signalée : voici son suivi. » (observé) et les étapes de saisie échouent. Le scénario 1.1 ne dépend pas de cet état (il n'asserte ni le lien « Signaler un problème » ni le bloc « Signalement » de la commande #1). Hors périmètre : règles serveur (tests/Feature/BuyerOrdersTest.php, KeyReportTest.php, SellerRatingTest.php), réponse du vendeur et arbitrage admin (litiges.md), paiement Stripe. La commande #1 est payée depuis 3 jours (les deux autres le jour même) : la note du vendeur, ouverte 2 jours après le paiement, y est donc disponible. Le scénario 1.2 enregistre cette note : au rejeu, le bouton s'appelle « Modifier ma note » au lieu de « Envoyer ma note ». Captures non envoyées (aucun envoi de fichier : fileinfo absent). Après connexion, la page d'arrivée est /profile (ou la page protégée demandée juste avant). Libellés : « Copier » existe deux fois si le guide d'activation est ouvert (bouton « Copier la clé de Celeste E2E » dans la ligne, « Copier » dans le guide) ; « Signaler un problème » est un lien « Signaler un problème avec Celeste E2E ». Messages de succès en role=status, erreurs de formulaire en role=alert.

## Test Scenarios

### 1. Commande payée

**Seed:** `e2e/tests/seed.spec.js`

#### 1.1. Le client consulte sa liste de commandes puis le détail avec la clé révélée

**File:** `e2e/tests/commande-payee.spec.js`

**Steps:**
  1. Se connecter avec client@e2e.test / password (http://127.0.0.1:8100/login), puis aller sur http://127.0.0.1:8100/profile/orders.
    - expect: Titre d'onglet « Mes commandes - ggdeals », h1 « Mes commandes »
    - expect: Tableau Numéro, Date, Articles, Total, Statut avec trois lignes « #3 », « #2 », « #1 » (ordre décroissant), chacune « 1 » article, « 31,50 € », « Payée », avec un lien « Voir la commande N »
  2. Cliquer sur le lien de la commande #1 (« Voir la commande 1 »).
    - expect: URL /profile/orders/1, titre d'onglet « Commande 1 - ggdeals », h1 « Commande #1 », lien « Retour aux commandes »
    - expect: Statut « Payée », « Dont frais de service » 1,50 €, Total 31,50 €
    - expect: Texte « Garantie ggdeals : tu peux signaler une clé qui ne marche pas jusqu’au … » avec lien « Ce qui est couvert » (/garantie) (la date dépend du jour d'exécution : ne pas figer le jour, seulement le début du texte)
    - expect: Section « Articles » : « Celeste E2E », « À activer sur Steam · Vendu par VendeurE2E », « 30,00 € », la clé révélée dans un élément code : « E2E-CLE-SANS-LITIGE », bouton « Copier la clé de Celeste E2E »
  3. Cliquer sur « Comment activer ? Celeste E2E sur Steam ».
    - expect: Un guide s'ouvre (dialogue) : « Activer Celeste E2E sur Steam », « Étape 1 : Ouvre Steam » à « Étape 5 : Installe le jeu », la clé E2E-CLE-SANS-LITIGE répétée à l'étape 4, lien « Voir le guide Steam en page complète », bouton « Fermer »
  4. Cliquer sur « Fermer ».
    - expect: Le guide se ferme, la section « Noter les vendeurs » est visible
  5. Aller sur http://127.0.0.1:8100/profile/orders/999.
    - expect: Page 404 « Page introuvable »

#### 1.2. Le client note le vendeur de la commande #1 [NON REJOUABLE]

**File:** `e2e/tests/commande-payee.spec.js`

**Steps:**
  1. Se connecter en client@e2e.test, aller sur http://127.0.0.1:8100/profile/orders/1 et, dans la région « VendeurE2E », cliquer sur « Envoyer ma note » sans choisir d'étoile.
    - expect: Erreur « Choisis une note de 1 à 5 étoiles. » et texte « Aucune étoile choisie »
  2. Choisir « 4 étoiles sur 5 » (bouton radio masqué visuellement : utiliser `check({ force: true })`), saisir « Clé reçue tout de suite. » dans « Commentaire (facultatif) » et cliquer sur « Envoyer ma note ».
    - expect: Message (role=status) « Merci, ta note est enregistrée. »
    - expect: Texte « 4 étoiles sur 5 choisies » et bouton « Modifier ma note »
  3. Recharger la page.
    - expect: « 4 étoiles sur 5 » est toujours coché, le commentaire est conservé

#### 1.3. Le client signale la clé de la commande #1 (validation puis envoi) [NON REJOUABLE]

**File:** `e2e/tests/commande-payee.spec.js`

**Steps:**
  1. Se connecter en client@e2e.test, aller sur http://127.0.0.1:8100/profile/orders/1 et cliquer sur le lien « Signaler un problème avec Celeste E2E » (donnée consommée : clé E2E-CLE-SANS-LITIGE).
    - expect: URL /profile/orders/1/keys/4/report, titre d'onglet « Signaler un problème - ggdeals », h1 « Signaler un problème », « Commande #1 · garantie ggdeals », lien « Retour à la commande »
    - expect: Bloc « Avant de signaler » avec lien « Voir le guide d’activation Steam » (nouvel onglet) et « Une clé ne se signale qu’une seule fois. »
    - expect: Cinq motifs radio : « Clé déjà utilisée », « Clé invalide », « Clé non reçue », « Mauvais launcher ou mauvaise région », « Clé révoquée » ; zone « Décris le problème » (1000 caractères), bouton de capture facultative (ne pas y envoyer de fichier), bouton « Envoyer mon signalement » et « Le vendeur a 72 h pour répondre. »
  2. Attendre le chargement complet de la page puis cliquer sur « Envoyer mon signalement » sans rien remplir.
    - expect: Deux erreurs (role=alert) : « Choisis le motif du signalement. » et « Décris le problème rencontré. »
    - expect: L'URL reste /profile/orders/1/keys/4/report
  3. Choisir le motif « Clé invalide », saisir « Steam affiche : code déjà activé. » dans « Décris le problème » et cliquer sur « Envoyer mon signalement ».
    - expect: Redirection vers /profile/reports/{id} (titre d'onglet « Signalement : Celeste E2E - ggdeals »)
    - expect: Alerte de succès (role=status) « Ton signalement est envoyé. Le vendeur a 72 h pour répondre. »
    - expect: Statut « Ouvert », Motif « Clé invalide », « Réponse attendue avant le … », « Commande #1 », « Sans réponse avant cette échéance, tu es remboursé automatiquement. »
    - expect: Historique : message de l'auteur « Toi » avec le texte saisi
  4. Aller sur http://127.0.0.1:8100/profile/reports.
    - expect: Le tableau (Jeu, Motif, Vendeur, Signalé le, Statut) contient une ligne « Celeste E2E » « Clé invalide » « VendeurE2E » « Ouvert » avec lien « Suivre le signalement de Celeste E2E » (les deux autres lignes, sur les commandes #2 et #3, viennent du seeder : statuts « Ouvert » et « Réponse du vendeur » au départ, qui changent si litiges.md a déjà été joué : ne pas asserter leur statut ici)
  5. Aller de nouveau sur http://127.0.0.1:8100/profile/orders/1/keys/4/report.
    - expect: Redirection vers /profile/reports/{id} avec le message « Cette clé a déjà été signalée : voici son suivi. » (une clé ne se signale qu'une fois)
