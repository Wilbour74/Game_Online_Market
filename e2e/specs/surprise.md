# Plan de test : Surprends-moi (/surprise)

## Application Overview

Tirage au sort d'un jeu en vente. Données du seeder : seuls Portal E2E (Steam, 10,00 €), Hadès E2E (Steam, 20,00 €) et Celeste E2E (Steam, 30,00 €) sont en vente, aucun genre (la liste « Genre » n'a que « Tous les genres »), aucun launcher autre que Steam. Hors périmètre : règles de tirage côté serveur (tests/Feature/SurpriseTest.php) et recommandations intelligentes. Le tirage est aléatoire : les scénarios filtrent pour obtenir un résultat déterministe (Steam + « 10 € maximum » ne laisse que Portal E2E). Le panier du visiteur n'est modifié que si le test clique sur « Ajouter au panier » (non prévu ici). Libellés en double : le lien « Surprends-moi » existe dans l'en-tête et le pied de page ; sur la page, « Launcher » et « Budget » sont des listes (combobox) du formulaire « Filtres du tirage ». Le résultat est annoncé aussi dans une zone `role=status`.

## Test Scenarios

### 1. Surprends-moi

**Seed:** `e2e/tests/seed.spec.js`

#### 1.1. Un tirage filtré affiche un jeu, la relance indique qu'il n'y a plus de nouveau jeu

**File:** `e2e/tests/surprise.spec.js`

**Steps:**
  1. Visiteur. Aller sur http://127.0.0.1:8100/surprise.
    - expect: Titre d'onglet « Surprends-moi - ggdeals », h1 « Surprends-moi »
    - expect: Formulaire « Filtres du tirage » avec listes « Genre » (Tous les genres), « Budget » (Aucun budget, 10 € maximum, 20 € maximum, 30 € maximum), « Launcher » (Tous, Steam, Epic Games, GOG, EA app, Ubisoft Connect), case « En promotion uniquement », bouton « Lancer le dé »
    - expect: Région « Résultat du tirage » : « Ton prochain jeu t’attend. » et « Appuie sur « Lancer le dé » pour en tirer un au hasard. »
  2. Choisir « Steam » dans « Launcher », « 10 € maximum » dans « Budget », puis cliquer sur « Lancer le dé ».
    - expect: La région « Résultat du tirage » affiche un article avec le titre « Portal E2E », « Jeu vidéo · Steam », « À partir de 10,00 € », « Prix du marché : 20,00 € », « -50 % », « 1 offre »
    - expect: Boutons « Ajouter au panier » et « Relancer », lien « Voir la fiche » vers /games/1
    - expect: La zone status contient « Jeu tiré : Portal E2E, à partir de 10,00 €, réduction de 50 %. »
  3. Cliquer sur « Relancer ».
    - expect: Toujours « Portal E2E » (seul jeu correspondant)
    - expect: La zone status ajoute « Tu as tout vu ! On repart de zéro. »
  4. Cliquer sur le lien « Voir la fiche ».
    - expect: URL /games/1, h1 « Portal E2E »

#### 1.2. Cas limite : des filtres sans jeu correspondant affichent un message et aucun jeu

**File:** `e2e/tests/surprise.spec.js`

**Steps:**
  1. Aller sur http://127.0.0.1:8100/surprise, choisir « GOG » dans « Launcher » et cliquer sur « Lancer le dé ».
    - expect: La région « Résultat du tirage » et la zone status affichent « Aucun jeu ne correspond, élargis tes filtres. »
    - expect: Aucun article de jeu, aucun bouton « Ajouter au panier »
  2. Remettre « Tous » dans « Launcher » et cliquer de nouveau sur « Lancer le dé ».
    - expect: Un jeu est tiré : h2 « Portal E2E », « Hadès E2E » ou « Celeste E2E » (tous valides, ne pas en figer un)
    - expect: Le message « Aucun jeu ne correspond » a disparu
