# Plan de test : espace vendeur (clés, statistiques, notifications de vente)

## Application Overview

Compte vendeur@e2e.test / password (pseudo VendeurE2E, vendeur approuvé avec profil complet). Données du seeder : 3 clés vendues « Celeste E2E » (30,00 €, Steam, 90,00 € de revenus cumulés, une vente il y a 3 jours, deux du jour) et 1 clé disponible à 30,00 € (« 1re / 1 », À NE JAMAIS modifier ni retirer : d'autres plans en dépendent, et le catalogue doit rester à 3 jeux) ; 3 notifications « Clé vendue : Celeste E2E (Steam) / Gains : 30,00 € » non lues ; 2 litiges ouverts (litiges.md). Après connexion, le vendeur arrive sur /profile (observé), pas sur /seller/keys ; le menu « Espace personnel » contient « Mes clés », « Statistiques » et « Litiges (2) » (le compteur change si litiges.md a déjà tourné : cibler le lien par /Litiges/). Hors périmètre : règles serveur (SellerKeysTest, SellerKeyPositionTest, SellerStatsTest, SellerBalanceTest, SaleNotificationTest, PriceSuggestionTest) ; réponse aux litiges (litiges.md). Suggestion de prix : le contrôleur (PriceSuggestionController, PriceSuggester) n'utilise que la base locale, aucun appel externe (vérifié dans le code) ; sur Celeste E2E l'écran affiche « Pas de prix suggéré : aucune offre ni prix initial pour ce jeu. » (observé). La recherche de jeu (/seller/games/search) est locale aussi. Aucun envoi de fichier. Messages de succès en role=status, erreurs de champs en role=alert. Libellés en double : « Mettre en vente » (bouton du formulaire) ; dans le tableau, les boutons « Modifier Celeste E2E » et « Retirer Celeste E2E » existent pour chaque ligne disponible (la clé du seeder et celle du test) : cibler la ligne par son prix, par exemple `getByRole('row').filter({ hasText: '50,00 €' })`. La page contient deux champs « Prix (EUR) » quand le dialogue de modification est ouvert (formulaire d'ajout et dialogue) : cibler `getByRole('dialog')`. Les statistiques et le tableau de bord admin ne doivent pas être figés sur la clé ajoutée : le scénario 1.1 la supprime avant de finir. ISOLATION ET REJEU : 1.1 ajoute puis retire sa propre clé (code E2E-EXPLO-VENDEUR-001, prix 45 puis 50, promotion 10 % : le prix après promotion doit rester supérieur à 30,00 € pour que la clé du seeder reste « 1re ») ; si le test échoue entre l'ajout et le retrait, la clé reste en vente à 45/50 € : au rejeu, le test doit retirer toute ligne de ce prix avant de commencer, sinon « 2e / 2 » devient « 3e / 3 ». Le scénario 1.3 (notifications) CONSOMME l'état « non lue » des 3 notifications du vendeur : il n'est pas rejouable sur la même base (au rejeu, la cloche affiche d'emblée « Notifications, aucune non lue » ; un test de relance doit donc le signaler ou ne vérifier que ce cas). 1.2 (statistiques) est en lecture seule mais ses nombres (3 clés vendues, 90,00 €) supposent que litiges.md n'a pas remboursé de clé (le remboursement n'est jamais cliqué, donc les chiffres sont stables) ; ne pas asserter « Clés disponibles » ni « Bloqué » si 1.1 peut s'exécuter en parallèle (les tests tournent un par un).

## Test Scenarios

### 1. Espace vendeur

**Seed:** `e2e/tests/seed.spec.js`

#### 1.1. Le vendeur ajoute, modifie puis retire sa propre clé sans toucher à celle du seeder

**File:** `e2e/tests/espace-vendeur.spec.js`

**Steps:**
  1. Se connecter avec vendeur@e2e.test / password (http://127.0.0.1:8100/login), puis aller sur http://127.0.0.1:8100/seller/keys.
    - expect: Titre d'onglet « Mes clés - ggdeals », h1 « Mes clés »
    - expect: Formulaire « Ajouter une clé » : « Jeu du catalogue », « Launcher d'activation » (Choisis un launcher, Steam, Epic Games, GOG, EA app, Ubisoft Connect), « Code de la clé », « Prix (EUR) », « Promotion en % (facultatif) », bouton « Mettre en vente »
    - expect: Liste « Liste de mes clés » (colonnes Jeu, Launcher, Prix, Promotion, Position, Statut, Mise en vente, Actions) avec trois lignes « Vendue » à 30,00 € et une ligne « Disponible » à 30,00 € en position « 1re / 1 » ; filtre « Filtrer par statut » (Tous les statuts, Disponible, Réservée, Vendue)
  2. Cliquer sur « Mettre en vente » sans rien remplir.
    - expect: Quatre erreurs (role=alert), dont « Le code de la clé est obligatoire. » et « Le prix est obligatoire. » (les deux autres demandent le jeu et le launcher)
    - expect: Aucune ligne ajoutée
  3. Dans « Jeu du catalogue », saisir « Cele » et choisir « Celeste E2E » ; choisir le launcher « Steam ».
    - expect: Le jeu choisi s'affiche avec un bouton « Changer »
    - expect: Message « Pas de prix suggéré : aucune offre ni prix initial pour ce jeu. » (aucune suggestion, aucun service externe)
  4. Saisir le code « E2E-EXPLO-VENDEUR-001 », le prix « 45 », laisser la promotion vide, puis cliquer sur « Mettre en vente ».
    - expect: Alerte de succès (role=status) « Clé ajoutée. »
    - expect: Une nouvelle ligne « Celeste E2E » « Steam » « 45,00 € » « Disponible » en position « 2e / 2 » ; la clé du seeder passe en « 1re / 2 »
  5. Sur la ligne à 45,00 €, cliquer sur « Modifier Celeste E2E », mettre le prix à 50 et la promotion à 10 dans le dialogue « Modifier la clé », puis cliquer sur « Enregistrer ».
    - expect: Alerte « Clé modifiée. », le dialogue se ferme
    - expect: La ligne affiche « 50,00 € » et « -10 % », position inchangée « 2e / 2 »
  6. Sur la ligne à 50,00 €, cliquer sur « Retirer Celeste E2E » puis confirmer par « Retirer la clé » dans le dialogue « Retirer cette clé de la vente ? » (« La clé de Celeste E2E ne sera plus proposée à la vente. »).
    - expect: Alerte « Clé retirée de la vente. »
    - expect: Plus aucune ligne à 50,00 € ; il reste quatre lignes de données dont la clé du seeder « Disponible » à 30,00 € en position « 1re / 1 »

#### 1.2. Les statistiques reflètent les trois ventes du seeder et changent de période

**File:** `e2e/tests/espace-vendeur.spec.js`

**Steps:**
  1. Se connecter en vendeur et cliquer sur le lien « Statistiques » du menu « Espace personnel ».
    - expect: URL /seller/stats, titre d'onglet « Statistiques - ggdeals », h1 « Statistiques », boutons « 7 jours », « 30 jours », « 90 jours »
    - expect: Bloc « Mes gains » : « Solde disponible » 0,00 € (« Ventes de 14 jours ou plus, sans litige »), « Bloqué (délai de garantie) » 90,00 €
    - expect: Revenus 90,00 €, Clés vendues 3, Panier moyen 30,00 €, « Sur 30 jours »
    - expect: Bloc « Avis des acheteurs » avec « 3 ventes » (la note dépend de commande-payee.md, joué avant : ne pas l'asserter) et « Les acheteurs te voient comme « Nouveau vendeur » jusqu’à 3 notes. »
    - expect: Tableau « Top 5 des jeux » : « 1. Celeste E2E », 3 ventes, 90,00 € ; « Clés par statut » : Vendue 3 (75 %) et Disponible 1 (25 %) quand aucune autre clé n'est en vente
  2. Cliquer sur le bouton « 7 jours ».
    - expect: L'URL devient /seller/stats?period=7
    - expect: Message « Sur 7 jours : revenus 90,00 €, 3 clés vendues. » et libellés « Sur 7 jours »

#### 1.3. Les notifications de vente sont lues puis marquées comme lues [NON REJOUABLE]

**File:** `e2e/tests/espace-vendeur.spec.js`

**Steps:**
  1. Se connecter en vendeur (arrivée sur /profile) et lire le bouton de cloche de l'en-tête.
    - expect: Le bouton s'appelle « Notifications, 3 non lues » avec le badge « 3 »
  2. Cliquer sur la cloche.
    - expect: Un panneau « Notifications » s'ouvre avec le bouton « Tout marquer comme lu » et trois entrées « Non lue. Clé vendue : Celeste E2E (Steam) » avec « Gains : 30,00 € · … »
  3. Cliquer sur « Tout marquer comme lu ».
    - expect: Le bouton de cloche devient « Notifications, aucune non lue » et le badge disparaît
    - expect: Les trois entrées restent listées, sans mention « Non lue. »
    - expect: Aucune alerte de succès n'est affichée (observé)
  4. Aller sur http://127.0.0.1:8100/seller/stats puis revenir sur /profile.
    - expect: La cloche reste « Notifications, aucune non lue »
