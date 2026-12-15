# Plan de test : catalogue (accueil, /games, fiche de jeu)

## Application Overview

Catalogue public de ggdeals. Données du seeder E2eSeeder : « Portal E2E » (/games/1, clé Steam 10,00 €, frais 0,50 €, prix du marché 20,00 €, -50 %) et « Hadès E2E » (/games/2, clé Steam 20,00 €, frais 1,00 €, prix du marché 40,00 €, -50 %), une clé chacune, vendeur « GGDeals » (stock plateforme), et « Celeste E2E » (/games/3, clé Steam 30,00 €, sans prix du marché, vendeur « VendeurE2E »). Les scénarios vendeur ne doivent ni retirer ni modifier cette clé de 30,00 €. Aucun genre n'est renseigné. Hors périmètre : la recherche simple puis l'ajout au panier d'un visiteur (parcours.spec.js), le panier (e2e/specs/panier.md), les règles de filtres côté serveur (tests/Feature/GameCatalogFiltersTest.php, GameCatalogTest.php, HomePageTest.php), l'assistant /games/chat et les recommandations intelligentes (services externes, non testés). Tous les scénarios sont en lecture seule, sans compte. Libellés en double à connaître : sur /games, « Rechercher un jeu » existe dans l'en-tête (champ de recherche globale) et dans la région « Filtres » : cibler `getByRole('region', { name: 'Filtres' }).getByLabel('Rechercher un jeu')`. « Réinitialiser les filtres » apparaît deux fois quand une recherche est active (région « Filtres » et région « Résultats ») : cibler la région voulue. « Surprends-moi » est un lien présent plusieurs fois (en-tête, bandeau, pied de page) : utiliser `.first()` ou cibler la région. Sur la fiche de jeu, les boutons « Ajouter au panier » (bloc Meilleure offre) et « Ajouter » (ligne d'offre, exact) coexistent. Observation : les champs de prix (« Prix min (€) » / « Prix max (€) ») ne filtrent pas pendant la saisie : il faut quitter le champ (touche Tab) pour appliquer le filtre. Un bouton « Conseiller jeux » (assistant IA) est présent en bas de /games : ne pas y toucher.

## Test Scenarios

### 1. Catalogue

**Seed:** `e2e/tests/seed.spec.js`

#### 1.1. Le visiteur parcourt l'accueil puis le catalogue, trie et filtre par prix

**File:** `e2e/tests/catalogue.spec.js`

**Steps:**
  1. Visiteur (état vierge). Aller sur http://127.0.0.1:8100/ et lire la page.
    - expect: Titre de l'onglet « Clés de jeux garanties - ggdeals »
    - expect: Titre principal (h1) « Trouve ton prochain jeu. Moins cher, et garanti. »
    - expect: Bloc « À la une » : lien vers /games/1 avec « Portal E2E », « -50 % », « À partir de 10,00 € »
    - expect: Région « Meilleures offres du moment » contenant le lien « Hadès E2E » (/games/2, « À partir de 20,00 € »)
  2. Cliquer sur le lien « Parcourir le catalogue ».
    - expect: URL http://127.0.0.1:8100/games, titre d'onglet « Catalogue des jeux - ggdeals », h1 « Catalogue des jeux »
    - expect: Texte « 3 jeux » et trois cartes (h2 « Portal E2E », « Hadès E2E », « Celeste E2E », dans cet ordre)
  3. Dans la région « Résultats », choisir « Prix décroissant » dans la liste « Trier par ».
    - expect: L'URL contient sort=price_desc
    - expect: Ordre des titres h2 des cartes : « Celeste E2E », « Hadès E2E », « Portal E2E »
  4. Dans la région « Filtres », saisir 15 dans « Prix max (€) » puis appuyer sur Tab (sans quitter le champ, rien n'est filtré).
    - expect: L'URL finit par contenir price_max=15 (et sort=price_desc)
    - expect: Seule la carte « Portal E2E » reste visible, « Hadès E2E » et « Celeste E2E » disparaissent
  5. Cocher « Epic Games » dans le groupe « Launcher d'activation », après avoir vidé « Prix max (€) » et appuyé sur Tab.
    - expect: Texte « Aucun jeu » et message « Aucun jeu ne correspond à ces filtres. » (aucune clé Epic dans le seeder)
    - expect: Deux boutons « Réinitialiser les filtres » : un dans « Filtres », un dans « Résultats »
  6. Cliquer sur « Réinitialiser les filtres » de la région « Résultats ».
    - expect: Retour à « 3 jeux », les trois cartes sont de nouveau visibles
    - expect: La case « Epic Games » est décochée

#### 1.2. Cas limite : une recherche sans résultat affiche l'état vide et se réinitialise

**File:** `e2e/tests/catalogue.spec.js`

**Steps:**
  1. Aller sur http://127.0.0.1:8100/games et saisir « zzzz » dans le champ « Rechercher un jeu » de la région « Filtres ».
    - expect: L'URL devient /games?search=zzzz
    - expect: Texte « Aucun jeu » et message « Aucun jeu ne correspond à ces filtres. »
    - expect: Un bouton « Effacer la recherche » apparaît dans la région « Filtres »
    - expect: Aucune carte de jeu
  2. Cliquer sur « Effacer la recherche » dans la région « Filtres ».
    - expect: Le champ de recherche est vide, l'URL ne contient plus search=
    - expect: Texte « 3 jeux » et les trois cartes sont revenues
  3. Saisir « portal » (minuscules) dans le même champ.
    - expect: Seule la carte « Portal E2E » reste visible (la recherche ignore la casse), l'URL contient search=portal

#### 1.3. La fiche de jeu affiche le prix final, l'offre et gère un jeu inexistant

**File:** `e2e/tests/catalogue.spec.js`

**Steps:**
  1. Aller sur http://127.0.0.1:8100/games/1.
    - expect: Titre d'onglet « Portal E2E - ggdeals », h1 « Portal E2E »
    - expect: Fil d'Ariane « Fil d’Ariane » avec liens « Accueil » (/) et « Catalogue » (/games)
    - expect: Texte « Clé PC · Steam — à activer sur ton compte Steam » et lien « Comment activer ? sur Steam » vers /activation/steam
    - expect: Bloc « Meilleure offre » : 10,00 €, « -50 % », « 0,50 € de frais », total « 10,50 € », « Prix de référence : 20,00 € », « 1 clé disponible auprès des vendeurs »
    - expect: Le code de la clé n'apparaît nulle part (texte « Le code de la clé n’est pas affiché avant l’achat. »)
  2. Lire le tableau « Offres des vendeurs ».
    - expect: En-têtes : Vendeur, Launcher, Type d’offre, Promotion, Prix final, Action
    - expect: Une ligne : « GGDeals » « Stock plateforme », « Steam », « Clé standard », promotion « — », prix final 10,00 € + 0,50 € = 10,50 €
    - expect: Un bouton « Ajouter » (exact) actif une fois la page hydratée (il est désactivé quelques instants au chargement : attendre avec expect toBeEnabled)
    - expect: Lien « Garantie ggdeals incluse » vers /garantie et lien « Retour au catalogue » vers /games
  3. Cliquer sur « Retour au catalogue », puis aller sur http://127.0.0.1:8100/games/999.
    - expect: Retour sur /games
    - expect: /games/999 : statut 404, titre d'onglet « Page introuvable - ggdeals », texte « Erreur 404 », h1 « Page introuvable », liens « Retour à l'accueil » et « Se connecter »
