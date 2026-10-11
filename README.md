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
