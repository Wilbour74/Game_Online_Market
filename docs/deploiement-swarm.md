# Déploiement Docker Swarm

Ce document explique comment ggdeals est déployé sur un VPS (OVH, Ubuntu 24.04, un seul nœud manager) avec Docker Swarm, GitHub Actions et GHCR.

## Architecture

```
GitHub (workflow release)                     VPS OVH (nœud manager Swarm)
┌──────────────────────────┐                  ┌──────────────────────────────────────┐
│ tag -> build -> tests    │                  │ stack "ggdeals" (réseau overlay net) │
│ push 2 images sur GHCR   │── ssh + scp ───> │                                      │
│ deploy (stack deploy)    │                  │  nginx x2 :80 ──> app x2 (php-fpm)   │
│ verify-rollback          │                  │                     │        │       │
└──────────────────────────┘                  │  worker x1   scheduler x1    │       │
GitHub (workflow sync-secrets)                │         db (MySQL) x1    redis x1    │
│ secrets GitHub ── ssh ──> docker secret     │  secrets Swarm versionnés (/run/secrets)
                                              └──────────────────────────────────────┘
ghcr.io/wilbour74/game_online_market:<version>         (app, worker, scheduler)
ghcr.io/wilbour74/game_online_market-nginx:<version>   (nginx + assets)
```

| Fichier | Rôle |
| --- | --- |
| `docker-compose.yml` | Développement local (code monté en volume, ne change pas). |
| `docker-stack.yml` | Production Swarm (images GHCR, secrets, réplicas, rollback). |
| `docker/php/Dockerfile.prod` | Image app : code + `vendor` + `public/build` embarqués, utilisateur non root. |
| `docker/php/entrypoint.sh` | Lit `/run/secrets/*`, les exporte en variables Laravel, met en cache config/routes/vues. |
| `docker/nginx/Dockerfile.prod` | Image nginx : conf intégrée + `public/` copié depuis l'image app. |
| `.github/workflows/ci.yml` | Release : tag, build, tests, push GHCR, deploy, vérification et rollback. |
| `.github/workflows/sync-secrets.yml` | Copie les secrets GitHub vers les secrets Swarm. |
| `deploy/swarm/bootstrap.sh` | Installation du serveur (Docker, Swarm, ufw). |
| `deploy/swarm/deploy.sh`, `verify.sh` | Scripts exécutés sur le serveur par la release. |

## Étapes, dans l'ordre

### 1. Le VPS

Commande un VPS Ubuntu 24.04 chez OVH, ajoute ta clé SSH publique à la création, puis teste la connexion :

```bash
ssh ubuntu@<ip-du-vps>
```

Crée aussi une clé dédiée au déploiement (sans passphrase) et autorise-la sur le serveur :

```bash
ssh-keygen -t ed25519 -f ggdeals_deploy -C "github-actions" -N ""
ssh-copy-id -i ggdeals_deploy.pub ubuntu@<ip-du-vps>
```

Ne commit jamais `ggdeals_deploy` (la clé privée) : elle va uniquement dans un secret GitHub.

### 2. Installer le serveur (une seule fois)

```bash
scp deploy/swarm/bootstrap.sh ubuntu@<ip-du-vps>:
ssh ubuntu@<ip-du-vps> "sudo bash bootstrap.sh"
```

Le script installe Docker Engine depuis le dépôt officiel, ajoute l'utilisateur au groupe `docker`, fait `docker swarm init`, ouvre 22/80/443 avec ufw (le 22 d'abord, pour ne pas te couper) et crée `~/ggdeals`. Il peut être relancé sans risque.

### 3. Configurer l'environnement GitHub `production`

Dans le dépôt : **Settings > Environments > New environment**, nom `production` (tu peux ajouter des reviewers obligatoires). Ajoute :

| Type | Nom | Valeur |
| --- | --- | --- |
| Secret | `SWARM_SSH_HOST` | IP ou nom du VPS |
| Secret | `SWARM_SSH_USER` | `ubuntu` |
| Secret | `SWARM_SSH_PRIVATE_KEY` | contenu de la clé privée `ggdeals_deploy` |
| Secret | `SWARM_SSH_PORT` | facultatif, 22 par défaut |
| Variable | `APP_URL` | URL publique, ex. `http://<ip-du-vps>` |
| Secret | `APP_KEY` | obligatoire (`php artisan key:generate --show`) |
| Secret | `DB_PASSWORD` | obligatoire |
| Secret | `DB_ROOT_PASSWORD` | obligatoire |
| Secrets | `STRIPE_SECRET`, `STRIPE_WEBHOOK_SECRET`, `RAWG_API_KEY`, `MAIL_PASSWORD`, `SENTRY_LARAVEL_DSN` | facultatifs |

Un secret facultatif absent est remplacé par la valeur neutre `__unset__`, que l'application ignore.

### 4. Synchroniser les secrets

**Actions > Synchroniser les secrets Swarm > Run workflow.** Pour chaque secret GitHub, le workflow crée un secret Swarm nommé `<nom>_<hash court>` (les secrets Swarm sont immuables, donc une nouvelle valeur donne une nouvelle version), écrit les versions dans `~/ggdeals/secrets.env` sur le serveur et supprime les anciennes versions plus utilisées. Les valeurs passent par stdin et ne sont jamais affichées. Le log se termine par `docker secret ls` (noms seulement).

Attention : `DB_PASSWORD` et `DB_ROOT_PASSWORD` ne sont lus par MySQL qu'à la création du volume. Les changer plus tard ne change pas le mot de passe déjà enregistré dans la base.

### 5. Lancer la release

**Actions > Release et deploiement Swarm > Run workflow**, avec une version (ex. `1.0.0`). Le pipeline :

1. crée le tag git, construit et teste (SQLite puis MySQL) ;
2. publie `game_online_market:<version>` et `game_online_market-nginx:<version>` (et `latest`) sur GHCR ;
3. si les secrets `SWARM_SSH_*` existent, copie `docker-stack.yml` sur le serveur et lance `docker stack deploy --with-registry-auth` ;
4. lance `php artisan migrate --force` dans une tâche `app` saine, puis attend la fin de la mise à jour ;
5. vérifie l'image de chaque service et fait `docker service rollback` en cas d'écart.

Les paquets GHCR sont privés par défaut : le serveur s'authentifie avec le token du workflow (`--with-registry-auth`). Aucune action manuelle n'est nécessaire.

Le site est ensuite disponible sur `APP_URL` (port 80). Il n'y a pas de HTTPS dans cette version : le port 443 est ouvert pour une future terminaison TLS.

## Démo pour le jury

```bash
# 1. Connexion au serveur distant
ssh ubuntu@<ip-du-vps>

# 2. Le cluster : un nœud manager
docker node ls

# 3. La stack déployée
docker stack ls
docker stack services ggdeals          # services, réplicas, images (version)
docker stack ps ggdeals                # tâches et nœuds

# 4. Logs d'un service
docker service logs --tail 50 ggdeals_app
docker service logs -f ggdeals_worker

# 5. Mise à l'échelle sans coupure
docker service scale ggdeals_app=3
docker service ps ggdeals_app
docker service scale ggdeals_app=2

# 6. Mise à jour vers une version précise, puis retour arrière
docker service update --with-registry-auth \
  --image ghcr.io/wilbour74/game_online_market:<version> ggdeals_app
docker service rollback ggdeals_app

# 7. Secrets (noms uniquement, jamais les valeurs)
docker secret ls
docker service inspect ggdeals_app --format '{{json .Spec.TaskTemplate.ContainerSpec.Secrets}}'
```

La mise à jour d'un service utilise `start-first` : la nouvelle tâche démarre et doit être saine avant que l'ancienne s'arrête. Si elle échoue, `failure_action: rollback` ramène la version précédente automatiquement.

## Critères d'évaluation

| Critère | Preuve |
| --- | --- |
| Environnements GitHub configurés | Environnement `production` (Settings > Environments), utilisé par les jobs `check-deploy`, `deploy`, `verify-rollback` de `ci.yml` et par `sync-secrets.yml`. |
| Images publiées sur GHCR | Job `push` de `ci.yml` : `ghcr.io/wilbour74/game_online_market` et `-nginx` (page Packages du dépôt). |
| Synchro des secrets GitHub vers Swarm | `.github/workflows/sync-secrets.yml`, puis `docker secret ls` sur le serveur. |
| Connexion au serveur distant | `ssh ubuntu@<ip-du-vps>` ; `deploy/swarm/bootstrap.sh` ; étapes SSH de `ci.yml`. |
| Présentation de la stack et commandes Swarm | Section « Démo pour le jury » : `docker node ls`, `docker stack ls/services/ps`, `docker service logs/scale/rollback`. |
| Deux fichiers compose distincts | `docker-compose.yml` (dev) et `docker-stack.yml` (Swarm). |

## Vérifier les fichiers sans serveur

```bash
docker build -f docker/php/Dockerfile.prod -t ggdeals-app:test .
docker build -f docker/nginx/Dockerfile.prod --build-arg APP_IMAGE=ggdeals-app:test -t ggdeals-nginx:test .

# Valeurs factices, uniquement pour valider la syntaxe
VERSION=0.0.0 APP_URL=http://localhost APP_KEY_VERSION=x DB_PASSWORD_VERSION=x \
DB_ROOT_PASSWORD_VERSION=x STRIPE_SECRET_VERSION=x STRIPE_WEBHOOK_SECRET_VERSION=x \
RAWG_API_KEY_VERSION=x MAIL_PASSWORD_VERSION=x SENTRY_LARAVEL_DSN_VERSION=x \
docker compose -f docker-stack.yml config
```

Ne lance pas `docker swarm init` ni `docker stack deploy` sur ton poste : ça modifierait ton Docker Desktop.
