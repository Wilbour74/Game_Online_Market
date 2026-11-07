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
| Umami (analytics) | [http://localhost:3000](http://localhost:3000) |
| GlitchTip (erreurs) | [http://localhost:8001](http://localhost:8001) |
| MySQL depuis l'hôte | `127.0.0.1:3307` |
| MySQL depuis les conteneurs | `db:3306` |
| Vite | `localhost:5173` lorsque le serveur de développement est lancé |

Pour phpMyAdmin, utilise les identifiants définis dans `.env` (`DB_USERNAME` et `DB_PASSWORD`).

## Analytics (Umami)

Umami tourne dans Docker (services `umami` et `umami_db`, PostgreSQL) et démarre avec `docker compose up -d`.

1. Ouvre [http://localhost:3000](http://localhost:3000) et connecte-toi avec `admin` / `umami`, puis change ce mot de passe.
2. Dans **Settings > Websites**, ajoute un site (domaine `localhost`) et copie son **Website ID**.
3. Dans `.env`, renseigne :
   ```env
   UMAMI_APP_SECRET=   # générer avec : openssl rand -hex 32
   UMAMI_WEBSITE_ID=   # l'ID copié à l'étape 2
   ```
4. Recharge la config : `docker compose exec app php artisan config:clear`.

Le script de suivi n'est injecté dans `resources/views/app.blade.php` que si `UMAMI_WEBSITE_ID` est défini : sans lui, aucun tracking (tests, CI). Les changements de page Inertia sont suivis automatiquement.

Pour suivre un événement métier côté Vue :

```js
window.umami?.track('add_to_cart', { game_id: game.id });
```

En production, définis aussi `UMAMI_SCRIPT_URL` (URL publique de l'instance Umami) et `UMAMI_DOMAINS` (domaines autorisés, séparés par des virgules).

## Suivi des erreurs (GlitchTip)

GlitchTip tourne dans Docker (services `glitchtip` et `glitchtip_db`, PostgreSQL ; il réutilise Redis, base 2) et démarre avec `docker compose up -d`. Il est compatible Sentry : Laravel utilise `sentry/sentry-laravel` et Vue utilise `@sentry/vue`.

1. Ouvre [http://localhost:8001](http://localhost:8001) et crée un compte (le premier compte crée l'organisation).
2. Crée deux projets : un **Laravel** (backend) et un **Vue** (frontend), puis copie leur DSN (**Settings > Client Keys**).
3. Dans `.env`, renseigne :
   ```env
   GLITCHTIP_SECRET_KEY=   # générer avec : openssl rand -hex 32
   SENTRY_LARAVEL_DSN=     # DSN du projet Laravel, en remplaçant localhost:8001 par glitchtip:8000
   VITE_SENTRY_DSN=        # DSN du projet Vue, tel quel (localhost:8001)
   ```
   Le backend tourne dans le conteneur `app` : il doit joindre GlitchTip par le réseau Docker (`glitchtip:8000`), alors que le navigateur passe par `localhost:8001`.
4. Recharge : `docker compose exec app php artisan config:clear` puis `docker compose exec app npm run build` (le DSN Vue est intégré au build).
5. Vérifie avec `docker compose exec app php artisan sentry:test` : l'erreur de test apparaît dans GlitchTip.

Sans DSN, rien n'est envoyé (c'est le cas des tests et de la CI). Les e-mails de GlitchTip arrivent dans Mailpit.

## Commandes utiles

### Développement frontend sans rebuild

Pour que Vite surveille les fichiers et actualise le navigateur automatiquement, démarre le serveur de développement dans un terminal dédié :

```bash
docker compose up -d
docker compose exec app npm run dev
```

Laisse ce terminal ouvert pendant que tu développes, puis ouvre l'application sur [http://localhost:8000](http://localhost:8000). Les modifications dans `resources/js/` et `resources/css/` sont prises en compte sans lancer `npm run build`. Arrête Vite avec `Ctrl+C` ; le build reste nécessaire avant un déploiement.

### Playground Laravel

Démarre d'abord les services Docker. Crée ou modifie un fichier PHP dans `.playground/`, par exemple `.playground/test.php`. Il est exécuté après le démarrage de Laravel et peut donc utiliser les modèles, services et helpers de l'application :

```bash
docker compose up -d
docker compose exec app php artisan playground test.php
```

Le fichier `.playground/test.php` contient un exemple de requête Eloquent. Les fichiers imbriqués sont acceptés, par exemple `docker compose exec app php artisan playground games/test.php`. Cette commande est limitée à l'environnement `local` et aux fichiers PHP présents dans `.playground/`.

Pour ouvrir le REPL interactif classique :

```bash
docker compose exec app php artisan tinker
```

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
4. Les jeux acceptés sont ajoutés ou actualisés dans `games`; leur identifiant Steam est conservé dans `steam_id`, avec l’image, les genres disponibles et le prix CheapShark non majoré dans `initial_price`. Une relance met à jour les mêmes jeux au lieu d’en créer des doublons.

La commande initiale ne réalise pas tout le travail dans le terminal : elle place un job dans la file Laravel puis rend la main. Le worker Docker (`worker`) traite une page RAWG et programme la page suivante jusqu’à ce que la limite soit atteinte ou que RAWG n’ait plus de résultats. Le worker doit donc rester démarré. Vérifie son état avec `docker compose ps`, suis son activité avec `docker compose logs -f worker` et consulte les jobs en échec dans `failed_jobs`.

Les logs Laravel utilisent une rotation quotidienne et sont conservés 14 jours (`storage/logs/laravel-YYYY-MM-DD.log`). Les événements de progression de l'import y sont consignés.

Pour actualiser les prix initiaux des jeux déjà importés, lance le seeder dédié :

```bash
docker compose run --rm app php artisan db:seed --class=GamesSeeder
```

Il interroge CheapShark pour les jeux qui ont un Steam AppID. Si aucun prix exploitable n’est disponible, le prix déjà enregistré est conservé.

## Générer des entrées de démonstration pour les jeux

En local uniquement, la commande suivante ajoute en file un job par jeu possédant un Steam AppID :

```bash
docker compose run --rm app php artisan games:generate-keys
```

La commande place un job dans la file pour chaque jeu ayant un Steam AppID. Pour chaque jeu, le job demande à CheapShark le prix le plus bas associé à cet AppID, puis calcule le prix enregistré avec une marge de 10 % (`prix CheapShark × 1,10`, arrondi à deux décimales). Il crée entre 5 et 10 lignes dans `game_key`, avec le `game_id`, le `price` et un code alphanumérique aléatoire de 32 caractères. Le code est une chaîne fictive : CheapShark ne fournit pas de clés d’activation Steam et ces codes ne peuvent pas activer de jeu. La table n’ajoute pas de colonnes de devise, de statut démo/actif, de slot ou d’identifiant CheapShark; les colonnes fonctionnelles déjà utilisées par l’application (statut, utilisateur, promotion et timestamps) restent présentes.

Si la commande est relancée, les codes disponibles (sans utilisateur assigné et au statut `available`) sont conservés et leur prix est actualisé; si le jeu n’a pas encore d’inventaire, 5 à 10 codes sont créés. Si CheapShark n’a aucun prix exploitable pour un jeu, aucune ligne n’est créée pour celui-ci. L’appel à CheapShark est limité en fréquence. La génération est réservée aux environnements `local` et `testing`; elle échoue en production. Ces données servent uniquement au développement et ne doivent pas être vendues ni présentées comme de vraies clés.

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

## Données de démonstration

Hors dépendance à RAWG, `php artisan db:seed` crée en environnement `local` ou `testing` des jeux avec genres, des clés de tous les statuts et 45 commandes réparties sur 90 jours. Le seeder `DemoDataSeeder` n'est pas appelé dans les autres environnements et refuse de s'exécuter si on le lance directement (`--class=DemoDataSeeder`) ; le relancer ne crée rien de plus.

```bash
docker compose exec app php artisan db:seed
```

Tous les comptes ont le mot de passe `password` :

| Compte | Rôle |
| --- | --- |
| `acheteur@ggdeals.test` | Acheteur avec des commandes |
| `client@ggdeals.test` | Second acheteur |
| `candidat@ggdeals.test` | Acheteur avec une demande vendeur en attente |
| `vendeur@ggdeals.test` | Vendeur |
| `vendeuse@ggdeals.test` | Seconde vendeuse |
| `admin@ggdeals.test` | Administrateur |

## Espace personnel par rôle

Les rôles sont cumulatifs (`admin` > `seller` > `user`) et vérifiés côté serveur par le middleware `role` et les policies. Un compte suspendu est déconnecté à sa requête suivante et ne peut plus se connecter.

Après connexion ou inscription, un admin arrive sur `/admin` et les autres comptes sur `/profile`. `/dashboard` redirige selon la même règle (`User::homeUrl()`).

Les dates sont stockées et affichées en UTC (`config/app.php`) : le découpage par jour des statistiques suit donc les jours UTC.

Les codes de clés sont chiffrés avec `APP_KEY` et leur unicité repose sur `code_hash`, un HMAC du code normalisé (seuls les lettres, leurs accents et les chiffres sont gardés, puis mis en majuscules : espaces, tirets, signe moins, soulignés, ponctuation et caractères invisibles disparaissent, variantes Unicode comprises) calculé avec cette même clé. `ABCD-1234`, `abcd 1234`, `abcd_1234` et `ABCD−1234` (signe moins) sont donc une seule et même clé.

**Ne change pas `APP_KEY` sur une base contenant de vraies clés.** Les effets réels :

- sans `APP_PREVIOUS_KEYS`, les codes ne se déchiffrent plus : le détail d'une commande payée tombe en erreur 500 et les acheteurs perdent l'accès à leurs clés. Les sessions et les cookies en cours sont aussi invalidés ;
- avec l'ancienne clé dans `APP_PREVIOUS_KEYS`, les codes restent lisibles, mais `code_hash` ne s'appuie que sur la clé courante : un code déjà présent sur la plateforme est de nouveau accepté, sans erreur visible.

Une rotation demande donc de recalculer `code_hash` de toutes les clés, en renseignant `APP_PREVIOUS_KEYS` le temps de l'opération.

Le code de clé ne quitte le serveur que sur le détail d'une commande payée, pour son acheteur : un admin ne voit que les clés de ses propres commandes. Il n'est pas gardé dans la session après une erreur de formulaire. Les rapports GlitchTip ne contiennent ni corps de requête, ni variables de la pile d'appels, ni valeurs SQL : `App\Support\SentryEventScrubber` les retire avant l'envoi (`before_send` dans `config/sentry.php`).

Les jetons de réinitialisation expirés sont purgés chaque jour par `auth:clear-resets`. Le service Docker `scheduler` (conteneur `laravel_scheduler`) lance `php artisan schedule:work` et démarre avec `docker compose up -d`. Vérifie son état avec `docker compose ps scheduler` et ses tâches avec `docker compose exec app php artisan schedule:list`.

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
