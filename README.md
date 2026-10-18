# Game Online Market

Application Laravel avec Vue, Inertia, MySQL et Redis, lancée avec Docker Compose.

## Prérequis

- Docker
- Docker Compose v2

## Premier lancement

Depuis la racine du projet :

```bash
cp .env.example .env
docker compose up -d --build
docker compose exec app composer install
docker compose exec app npm install
docker compose exec app php artisan key:generate
docker compose exec app npm run build
docker compose exec app php artisan migrate
```

Si le fichier `.env` existe déjà, ne le remplace pas par `.env.example` : vérifie plutôt que `DB_DATABASE` vaut `gameonlinemarket`.

L'application est disponible sur [http://localhost:8000](http://localhost:8000).

## Services locaux

| Service | Adresse ou connexion |
| --- | --- |
| Application | [http://localhost:8000](http://localhost:8000) |
| phpMyAdmin | [http://localhost:8080](http://localhost:8080) |
| Mailpit | [http://localhost:8025](http://localhost:8025) |
| MySQL depuis l'hôte | `127.0.0.1:3307` |
| MySQL depuis les conteneurs | `db:3306` |
| Vite | `localhost:5173` lorsque le serveur de développement est lancé |

Pour phpMyAdmin, utilise les identifiants définis dans `.env` (`DB_USERNAME` et `DB_PASSWORD`).

## Commandes utiles

```bash
# Démarrer tous les services
docker compose up -d

# Voir l'état des services
docker compose ps

# Voir les journaux de l'application et de Nginx
docker compose logs --tail=100 app nginx

# Appliquer les nouvelles migrations sans supprimer les données
docker compose exec app php artisan migrate

# Arrêter les services sans supprimer les volumes de données
docker compose down
```

## Importer les jeux les plus populaires

Ajoute ta clé API RAWG dans `RAWG_API_KEY` du fichier `.env`, puis lance depuis la racine du projet :

```bash
docker compose run --rm app php artisan games:import
```

Cette commande **ajoute ou met à jour** le catalogue; elle ne supprime pas les jeux déjà présents. Le nombre par défaut est un maximum de 2 000 jeux vérifiés sur Steam. Pour choisir un autre maximum, lance `docker compose run --rm app php artisan games:import --limit=500`.

Le processus fonctionne ainsi :

1. Laravel lit les jeux RAWG récents/populaires page par page, jusqu’à atteindre la limite demandée. RAWG peut donc fournir plus de résultats que le nombre final à importer.
2. Chaque jeu est recherché sur Steam. Il est retenu uniquement lorsqu’un résultat Steam de type jeu correspond sans ambiguïté au titre après normalisation. Les jeux sans correspondance unique sont ignorés.
3. Les jeux gratuits connus et les titres taggés « Free to Play » sont ignorés.
4. Les jeux acceptés sont ajoutés ou actualisés dans `games`; leur identifiant Steam est conservé dans `steam_id`, avec l’image et les genres disponibles. Une relance met à jour les mêmes jeux au lieu d’en créer des doublons.

La commande initiale ne réalise pas tout le travail dans le terminal : elle place un job dans la file Laravel puis rend la main. Le worker Docker (`worker`) traite une page RAWG et programme la page suivante jusqu’à ce que la limite soit atteinte ou que RAWG n’ait plus de résultats. Le worker doit donc rester démarré. Vérifie son état avec `docker compose ps`, suis son activité avec `docker compose logs -f worker` et consulte les jobs en échec dans `failed_jobs`.

Les logs Laravel utilisent une rotation quotidienne et sont conservés 14 jours (`storage/logs/laravel-YYYY-MM-DD.log`). Les événements de progression de l'import y sont consignés.

## Générer des entrées de démonstration pour les jeux

En local uniquement, la commande suivante ajoute en file un job par jeu possédant un Steam AppID :

```bash
docker compose run --rm app php artisan games:generate-keys
```

La commande place un job dans la file pour chaque jeu ayant un Steam AppID. Pour chaque jeu, le job demande à CheapShark le prix le plus bas associé à cet AppID, puis calcule le prix enregistré avec une marge de 10 % (`prix CheapShark × 1,10`, arrondi à deux décimales). Il crée entre 5 et 10 lignes dans `game_key`, avec le `game_id`, le `price` et un code alphanumérique aléatoire de 32 caractères. Le code est une chaîne fictive : CheapShark ne fournit pas de clés d’activation Steam et ces codes ne peuvent pas activer de jeu. La table n’ajoute pas de colonnes de devise, de statut démo/actif, de slot ou d’identifiant CheapShark; les colonnes fonctionnelles déjà utilisées par l’application (statut, utilisateur, promotion et timestamps) restent présentes.

Si la commande est relancée, les codes disponibles (sans utilisateur assigné et en attente de paiement) sont conservés et leur prix est actualisé; si le jeu n’a pas encore d’inventaire, 5 à 10 codes sont créés. Si CheapShark n’a aucun prix exploitable pour un jeu, aucune ligne n’est créée pour celui-ci. L’appel à CheapShark est limité en fréquence. La génération est réservée aux environnements `local` et `testing`; elle échoue en production. Ces données servent uniquement au développement et ne doivent pas être vendues ni présentées comme de vraies clés.

## Tout orchestrer : import puis génération

Pour importer d’abord les jeux puis démarrer automatiquement la génération des entrées à la fin de l’import, utilise la commande globale :

```bash
docker compose run --rm app php artisan games:refresh
```

La commande orchestre les étapes suivantes :

1. Vérifie l’environnement (`local` ou `testing`), la limite et la présence de `RAWG_API_KEY`.
2. Si `--fresh` est fourni, supprime **toutes les données de toutes les tables de la base configurée**, puis rejoue les migrations. Sans `--fresh`, elle conserve la base et l’import met à jour les jeux existants.
3. Place le job d’import RAWG en file.
4. Après la fin de l’import, ajoute un job de génération CheapShark pour chaque jeu du catalogue ayant un Steam AppID — pas seulement les jeux nouvellement insérés.

Exemples :

```bash
# Importer ou mettre à jour le catalogue et générer les entrées, sans effacer les données
docker compose run --rm app php artisan games:refresh

# Même cycle, limité à 500 jeux
docker compose run --rm app php artisan games:refresh --limit=500

# Effacer toutes les tables, rejouer les migrations, puis lancer tout le cycle
docker compose run --rm app php artisan games:refresh --fresh --limit=2000
```

**Attention : `--fresh` est destructif.** Il supprime notamment les utilisateurs, commandes, jeux, clés et relations stockés dans cette base. N’utilise cette option que si tu souhaites vraiment repartir de zéro. Les deux phases sont asynchrones : le terminal confirme seulement que l’orchestration a été mise en file, pas que les 2 000 imports ou toutes les recherches CheapShark sont terminés. Démarre et laisse fonctionner le worker (`docker compose up -d worker`), surveille les logs (`docker compose logs -f worker`) et vérifie les jobs en échec dans `failed_jobs`. La durée dépend des vérifications Steam, des limites des API et du nombre de jeux ayant un prix CheapShark.

## Tests

Les tests essentiels du catalogue sont regroupés dans un seul fichier, `tests/Feature/GameCatalogTest.php` : il vérifie l’orchestration import → génération, l’association d’un jeu à une correspondance Steam exacte et la génération/réutilisation des codes avec le prix majoré. Le fichier utilise une base SQLite en mémoire et rejoue les migrations; il ne modifie donc pas les données MySQL de développement.

Lancer toute la suite :

```bash
docker compose run --rm app php artisan test
```

Lancer uniquement les tests centralisés du catalogue :

```bash
docker compose run --rm app php artisan test --filter=GameCatalogTest
```

Pour utiliser Vite en développement avec rechargement automatique, lance cette commande dans un terminal dédié :

```bash
docker compose exec app npm run dev -- --host 0.0.0.0
```

## Changer le nom de la base

Le nom doit être identique dans `DB_DATABASE` du fichier `.env` et `MYSQL_DATABASE` dans `docker-compose.yml`. Le conteneur MySQL ne crée automatiquement cette base qu'à sa première initialisation. Si le volume MySQL existe déjà, crée la nouvelle base et donne les droits à l'utilisateur Laravel, en remplaçant `nouvelle_base` par le nom choisi :

```bash
docker compose exec -T db mysql -uroot -proot -e "CREATE DATABASE IF NOT EXISTS nouvelle_base CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci; GRANT ALL PRIVILEGES ON nouvelle_base.* TO 'laravel'@'%';"
```

Mets ensuite `DB_DATABASE` et `MYSQL_DATABASE` à `nouvelle_base`, puis applique le schéma :

```bash
docker compose exec app php artisan migrate
```

## Réinitialiser la base

La commande suivante supprime toutes les tables et leurs données avant de rejouer les migrations :

```bash
docker compose exec app php artisan migrate:fresh --force
```

Ne l'utilise que si tu veux réellement effacer les données de la base configurée.
