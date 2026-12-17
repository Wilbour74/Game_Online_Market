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
<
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

## Conseiller jeux (Ollama / NVIDIA NIM)

Le conseiller flottant s'affiche sur `/games`. Il recommande uniquement des jeux présents dans le catalogue, et refuse les demandes hors sujet.

**En local, avec Ollama dans Docker** : le service `ollama` est dans le profil `ollama`, il n'est pas lancé par `docker compose up -d`.
1. Dans `.env` : `OLLAMA_API=ollama`, `OLLAMA_URL=http://ollama:11434`, `OLLAMA_MODEL=llama3.2:3b`, `OLLAMA_TIMEOUT=120`.
2. Démarre Ollama et télécharge le modèle, une seule fois : il est gardé dans le volume `ollamadata`.
   ```bash
   docker compose --profile ollama up -d ollama ollama-pull
   docker compose logs -f ollama-pull   # attendre « success »
   docker compose exec app php artisan config:clear
   ```

**Ollama installé sur ta machine** : `OLLAMA_URL=http://host.docker.internal:11434`. Sous Windows, définis `OLLAMA_HOST=0.0.0.0:11434` et redémarre Ollama. Si Laravel tourne hors de Docker, utilise `http://127.0.0.1:11434`.

**NVIDIA NIM (API compatible OpenAI)** : `OLLAMA_API=openai`, `OLLAMA_URL=https://integrate.api.nvidia.com/v1`, `OLLAMA_MODEL=nvidia/nemotron-3.5-lightning-30b-a3b` et `NVIDIA_API_KEY=nvapi-...` (clé créée sur build.nvidia.com, à ne jamais commit). Rien à lancer en local : c'est la configuration par défaut de `docker compose up -d`.

**En production (Swarm)** : plus de service `ollama`, le conseiller appelle NVIDIA NIM (`OLLAMA_API: openai` dans `docker-stack.yml`).
1. Ajoute le secret GitHub `NVIDIA_API_KEY` (environnement `production`), puis lance le workflow « Synchroniser les secrets Swarm ».
2. Facultatif : la variable GitHub `OLLAMA_MODEL` change le modèle (défaut `nvidia/nemotron-3.5-lightning-30b-a3b`).
3. Fais une release.

Sans modèle joignable (ou sans clé), le catalogue reste utilisable et le conseiller affiche un message d'indisponibilité. Avec Ollama sur CPU, une réponse prend environ 20 à 40 s : nginx attend jusqu'à 150 s (`fastcgi_read_timeout`).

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

### REPL Laravel

Pour tester du code avec les modèles et services de l'application :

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

## Tests de bout en bout (Playwright)

Les tests pilotent un vrai navigateur. Ils se lancent **sur ta machine, pas dans le conteneur** : le dossier `e2e/` a son propre `node_modules`. Il faut Node.js, PHP 8.4 ou plus avec `pdo_sqlite`, `vendor` et les assets compilés (`docker compose exec app npm run build`).

```bash
cd e2e
npm ci
npm run install:browsers   # une seule fois
npm test                   # ou npm run test:ui
```

Playwright démarre l'application sur le port 8100 avec sa propre base `database/e2e.sqlite`, recréée à chaque lancement par `E2eSeeder` : ta base de développement n'est pas touchée.

**Dans la CI** : `.github/workflows/e2e.yml` lance toute la suite sur chaque pull request, et `ci.yml` la relance avant une release : un échec bloque le tag et le déploiement. Si un test échoue, le rapport HTML et les traces sont dans l'artefact `playwright-report` du run (conservé 7 jours). Décompresse-le, puis ouvre `playwright-report/index.html`.

**MCP Playwright** : `.mcp.json` le déclare pour Claude Code. Après `npm ci` et `npm run install:browsers` dans `e2e/`, relance Claude Code à la racine du projet et accepte le serveur `playwright`. Claude peut alors ouvrir l'application et y naviguer.

**Agents Playwright** : `.claude/agents/` contient `playwright-test-planner` (explore l'application et écrit un plan dans `e2e/specs/`), `playwright-test-generator` (transforme le plan en tests) et `playwright-test-healer` (répare les tests en échec). Ils passent par le serveur MCP `playwright-test`, à accepter lui aussi. Exemple : « utilise playwright-test-planner pour planifier les tests du panier ».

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

La commande place un job dans la file pour chaque jeu ayant un Steam AppID. Pour chaque jeu, le job demande à CheapShark le prix le plus bas associé à cet AppID, puis calcule le prix enregistré avec une marge de 10 % (`prix CheapShark × 1,10`, arrondi à deux décimales). Il enregistre aussi ce prix CheapShark, sans majoration, dans `games.initial_price` : le catalogue (`/games`) le barre quand une offre est moins chère. Il crée entre 5 et 10 lignes dans `game_key`, avec le `game_id`, le `price` et un code alphanumérique aléatoire de 32 caractères. Le code est une chaîne fictive : CheapShark ne fournit pas de clés d’activation Steam et ces codes ne peuvent pas activer de jeu. La table n’ajoute pas de colonnes de devise, de statut démo/actif, de slot ou d’identifiant CheapShark; les colonnes fonctionnelles déjà utilisées par l’application (statut, utilisateur, promotion et timestamps) restent présentes.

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

`php artisan db:seed` remplit une base locale avec de vrais jeux importés de RAWG, puis des clés, des comptes et des commandes construits sur ce catalogue. La seed est réservée aux environnements `local` et `testing` : chaque seeder le vérifie, même lancé seul avec `--class`.

```bash
docker compose exec app php artisan db:seed
```

### Prérequis et durée

- `RAWG_API_KEY` renseignée dans `.env` (clé gratuite sur [rawg.io/apidocs](https://rawg.io/apidocs)), puis `php artisan config:clear`. Sans elle, la seed s'arrête avant toute écriture.
- Un accès réseau à RAWG, à la recherche du Steam Store et à CheapShark. La seed ne fonctionne pas hors ligne.
- Le worker n'est pas nécessaire : la seed exécute elle-même les jobs d'import et de clés, et ne rend la main qu'une fois tout en base.

Compter **2 à 4 minutes pour 50 jeux** : chaque jeu RAWG est cherché sur Steam (attente de `STEAM_SEARCH_DELAY_MS` avant chaque recherche), puis chaque jeu retenu est chiffré sur CheapShark (attente de `CHEAPSHARK_REQUEST_DELAY_MS`, 1,1 s par défaut). La console affiche la progression de l'import page par page (jeux retenus et total), puis le nombre de jeux et de genres importés, le nombre de jeux à chiffrer avec une estimation, une barre de progression et la durée de chaque étape. Une relance est plus rapide côté Steam (correspondances en cache), pas côté CheapShark.

### Réglages

| Variable | Défaut | Rôle |
| --- | --- | --- |
| `RAWG_API_KEY` | vide | Clé de l'API RAWG, obligatoire |
| `RAWG_SEED_LIMIT` | `50` | Nombre maximal de jeux importés par la seed, 12 au minimum |
| `STEAM_SEARCH_DELAY_MS` | `250` | Attente avant chaque recherche Steam |
| `CHEAPSHARK_REQUEST_DELAY_MS` | `1100` | Attente avant chaque appel CheapShark |
| `GGDEALS_GUARANTEE_DAYS` | `14` | Jours après le paiement pendant lesquels l'acheteur peut signaler une clé (page `/garantie`) |

### Étapes

1. **Catalogue** (`GamesSeeder`) : `ImportGamesJob` lit RAWG page par page ; seuls les jeux validés sur Steam sont gardés, comme avec `games:import`. Les noms, images et genres viennent de RAWG, et les images sont servies par RAWG. La seed s'arrête si l'import donne moins de 12 jeux avec un Steam AppID ou moins de 6 genres : le reste des données ne serait pas représentatif.
2. **Stock ggdeals** (`GamesKeysSeeder`) : `GenerateGameKeysJob` crée 5 à 10 clés sans vendeur par jeu, au prix CheapShark majoré de 10 %. Un jeu sans prix CheapShark n'a pas de stock.
3. **Comptes, offres et commandes** (`DemoDataSeeder`), dans une seule transaction : les vendeurs reçoivent des offres proches du prix CheapShark (± 15 %, ou un prix plausible si le jeu n'en a pas), une sur trois en promotion de 5 à 80 %. Plus de 60 commandes, payées et en attente, sont réparties sur 90 jours, dont certaines aujourd'hui et de part et d'autre du début des périodes de 7, 30 et 90 jours. Une commande payée donne des clés `sold`, une commande en attente des clés `reserved` ; une clé n'est que dans une seule commande et `unit_price` vaut son prix remisé. Quatre signalements de `acheteur@` sont ajoutés, dans le délai de garantie : un ouvert (avec une capture, échéance dans le futur) et un contesté sur des clés de `vendeur@`, un remboursé (faux identifiant `re_demo_…`, aucun appel Stripe) et un rejeté par un admin sur une clé du stock ggdeals.

Si RAWG, Steam ou CheapShark ne répond pas, la seed s'arrête avec un message qui nomme le service. Exception : quand CheapShark limite les requêtes (HTTP 429), chaque appel est réessayé jusqu'à 4 fois, en attendant ce que demande `Retry-After` (sinon 2, 4 puis 8 s, 30 s au plus). Si la limite dure encore, la seed ne s'arrête pas : ce jeu et les suivants reçoivent un prix de repli (leur prix connu, sinon un prix plausible entre 4,99 € et 59,99 €) et la console l'indique. `php artisan db:seed --class=GamesKeysSeeder` reprend plus tard les vrais prix. Une panne ne laisse ni compte ni commande à moitié créés ; le catalogue et le stock déjà importés restent et sont réutilisés à la relance.

**Les codes de clés générés sont fictifs** : ils n'activent aucun jeu et ne doivent être ni vendus ni présentés comme de vraies clés.

### Comptes de démonstration

Tous les comptes ont le mot de passe `password` :

| Compte | Rôle | État et usage |
| --- | --- | --- |
| `acheteur@ggdeals.test` | Acheteur | Plus de 10 commandes (pagination), payées et en attente, dont une clé d'un vendeur anonymisé |
| `client@ggdeals.test` | Acheteur | Second acheteur |
| `candidat@ggdeals.test` | Acheteur | Demande vendeur en attente |
| `refuse@ggdeals.test` | Acheteur | Demande vendeur refusée |
| `suspendu@ggdeals.test` | Acheteur | Compte suspendu, avec des commandes |
| `vendeur@ggdeals.test` | Vendeur | Plus de 15 clés dans les trois statuts, ventes sur 7, 30 et 90 jours |
| `vendeuse@ggdeals.test` | Vendeuse | Seconde vendeuse, ventes sur 7, 30 et 90 jours |
| `debutant@ggdeals.test` | Vendeuse | Approuvée, quelques offres, aucune vente (statistiques vides) |
| `admin@ggdeals.test` | Administrateur | Une commande payée et une en attente |
| `admin2@ggdeals.test` | Administrateur | Second administrateur |
| `test@example.com` | Acheteur | Compte de test |

S'y ajoute un ancien vendeur fermé par `UserAccountService::close()` : anonymisé (« Utilisateur supprimé »), il ne peut plus se connecter, mais ses ventes restent et leurs acheteurs lisent toujours leurs clés.

### Relancer la seed sans tout effacer

```bash
docker compose exec app php artisan db:seed
```

Une relance ne crée aucun doublon et ne lève pas d'erreur. Elle réimporte les jeux RAWG du moment : un jeu déjà en base est mis à jour (`licence` = `RAWG-<id>`) plutôt que dupliqué, mais le classement RAWG évolue, donc de nouveaux jeux peuvent s'ajouter ; les clés et les commandes portent sur les jeux du dernier passage de `GamesSeeder`, mémorisés dans le cache. Le stock garde ses clés disponibles et reçoit le prix CheapShark du jour. Les comptes, offres et commandes ne sont pas recréés : une clé vendue du stock porte le code fictif `GGDEALS-DEMO-SEED-0001`, que la seed retrouve à la relance. Le site ne modifie ni ne supprime une clé vendue, et la fermeture d'un compte garde ses ventes : fermer des comptes, changer des e-mails ou retirer des offres pendant une démonstration n'empêche pas la relance. Une étape peut être rejouée seule, dans l'ordre : `--class=GamesSeeder`, `--class=GamesKeysSeeder`, puis `--class=DemoDataSeeder` ; après un `php artisan cache:clear`, repasser par `GamesSeeder`.

Les comptes d'une version précédente de la seed sont repris tels quels ; si l'un d'eux n'a plus le rôle ou l'état prévu (un `admin2@` simple acheteur, un `suspendu@` réactivé…), la console l'indique sans le corriger. Les jeux fictifs qu'elle créait (`licence` en `DEMO-…`) ne sont plus créés mais ne sont pas supprimés : pour repartir d'une base propre, voir [Réinitialiser la base](#réinitialiser-la-base), qui efface toutes les données.

## Espace personnel par rôle

Les rôles sont cumulatifs (`admin` > `seller` > `user`) et vérifiés côté serveur par le middleware `role` et les policies. Un compte suspendu est déconnecté à sa requête suivante et ne peut plus se connecter.

Après connexion ou inscription, un admin arrive sur `/admin` et les autres comptes sur `/profile`. `/dashboard` redirige selon la même règle (`User::homeUrl()`).

Les dates sont stockées et affichées en UTC (`config/app.php`) : le découpage par jour des statistiques suit donc les jours UTC.

Les codes de clés sont chiffrés avec `APP_KEY` et leur unicité repose sur `code_hash`, un HMAC du code normalisé (seuls les lettres, leurs accents et les chiffres sont gardés, puis mis en majuscules : espaces, tirets, signe moins, soulignés, ponctuation et caractères invisibles disparaissent, variantes Unicode comprises) calculé avec cette même clé. `ABCD-1234`, `abcd 1234`, `abcd_1234` et `ABCD−1234` (signe moins) sont donc une seule et même clé.

**Ne change pas `APP_KEY` sur une base contenant de vraies clés.** Les effets réels :

- sans `APP_PREVIOUS_KEYS`, les codes ne se déchiffrent plus : le détail d'une commande payée tombe en erreur 500 et les acheteurs perdent l'accès à leurs clés. Les sessions et les cookies en cours sont aussi invalidés ;
- avec l'ancienne clé dans `APP_PREVIOUS_KEYS`, les codes restent lisibles, mais `code_hash` ne s'appuie que sur la clé courante : un code déjà présent sur la plateforme est de nouveau accepté, sans erreur visible.

Une rotation demande donc de recalculer `code_hash` de toutes les clés, en renseignant `APP_PREVIOUS_KEYS` le temps de l'opération.

Les litiges (`/seller/disputes`, `/admin/disputes`) se règlent par un remboursement Stripe partiel du montant de la ligne (`unit_price`, plus `service_fee` si la colonne existe), l'identifiant du remboursement étant gardé dans `key_reports.stripe_refund_id`. Sans `STRIPE_SECRET`, le remboursement est refusé avec un message clair et le litige ne passe jamais à `refunded`. La commande `php artisan disputes:expire` (toutes les heures, via le scheduler) rembourse les signalements restés `open` après leur échéance de 72 h. Une clé remboursée ne compte plus dans les ventes ni les revenus ; après un remplacement, le nouveau code peut être signalé à son tour (unicité sur la clé et l'empreinte du code signalé).

Les captures jointes à un signalement sont stockées sur le disque privé `key_reports` (`storage/app/private/key-reports`), jamais dans `public/`. Elles ne sont servies que par `/reports/{id}/screenshot`, à l'acheteur, au vendeur concerné et aux admins.

Le code de clé ne quitte le serveur que sur le détail d'une commande payée, pour son acheteur : un admin ne voit que les clés de ses propres commandes. Il n'est pas gardé dans la session après une erreur de formulaire. Les rapports GlitchTip ne contiennent ni corps de requête, ni variables de la pile d'appels, ni valeurs SQL : `App\Support\SentryEventScrubber` les retire avant l'envoi (`before_send` dans `config/sentry.php`).

Les jetons de réinitialisation expirés sont purgés chaque jour par `auth:clear-resets`. Le service Docker `scheduler` (conteneur `laravel_scheduler`) lance `php artisan schedule:work` et démarre avec `docker compose up -d`. Vérifie son état avec `docker compose ps scheduler` et ses tâches avec `docker compose exec app php artisan schedule:list`.

## Déploiement

La production tourne sur Docker Swarm (images publiées sur GHCR, secrets synchronisés depuis GitHub). Le guide complet, la démo pour le jury et les commandes Swarm sont dans [docs/deploiement-swarm.md](docs/deploiement-swarm.md). Le développement local utilise `docker-compose.yml`, la production `docker-stack.yml`.

## Tests

Les tests essentiels du catalogue sont regroupés dans un seul fichier, `tests/Feature/GameCatalogTest.php` : il vérifie l’orchestration import → génération, l’association d’un jeu à une correspondance Steam exacte et la génération/réutilisation des codes avec le prix majoré. Le fichier utilise une base SQLite en mémoire et rejoue les migrations; il ne modifie donc pas les données MySQL de développement.

La seed est testée par `tests/Feature/RawgSeedTest.php` (ordre des étapes, pannes de chaque API, seuils, idempotence, garde-fous) et `tests/Feature/DemoDataSeederTest.php` (contenu et cohérence des données). RAWG, Steam et CheapShark y sont simulés avec `Http::fake` et `Http::preventStrayRequests()` : la suite tourne sans clé RAWG ni accès réseau.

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
