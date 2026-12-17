# Déploiement Docker Swarm

Ce document explique comment ggdeals est déployé sur un VPS (OVH, Ubuntu 24.04, un seul nœud manager) avec Docker Swarm, GitHub Actions et GHCR.

## Architecture

```
GitHub (workflow release)                     VPS OVH (nœud manager Swarm)
┌──────────────────────────┐                  ┌──────────────────────────────────────┐
│ tag -> build -> tests    │                  │ stack "ggdeals" (réseau overlay net) │
│ push 2 images sur GHCR   │── ssh + scp ───> │                                      │
│ deploy (stack deploy)    │                  │ caddy :80/:443 > nginx x2 > app x2   │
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
| Secret | `SWARM_SSH_KNOWN_HOSTS` | recommandé : clé d'hôte du VPS (voir ci-dessous) |
| Secret | `SWARM_SECRET_SALT` | recommandé : sel aléatoire pour le suffixe des secrets Swarm |
| Secret | `GHCR_PULL_USER` | compte GitHub qui télécharge les images privées |
| Secret | `GHCR_PULL_TOKEN` | jeton classique de ce compte, scope `read:packages` seulement |
| Variable | `APP_DOMAIN` | nom de domaine (ex. `ggdeals.example`), voir « Nom de domaine et HTTPS ». Vide : HTTP simple |
| Variable | `APP_URL` | URL publique, ex. `http://<ip-du-vps>` ; ignorée si `APP_DOMAIN` est défini (devient `https://<domaine>`) |
| Variables | `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_FROM_ADDRESS` | serveur d'envoi, voir « E-mails ». Sans elles, aucun e-mail ne part |
| Secret | `APP_KEY` | obligatoire (`php artisan key:generate --show`) |
| Secret | `DB_PASSWORD` | obligatoire |
| Secret | `DB_ROOT_PASSWORD` | obligatoire |
| Secrets | `STRIPE_SECRET`, `STRIPE_WEBHOOK_SECRET`, `RAWG_API_KEY`, `MAIL_PASSWORD`, `SENTRY_LARAVEL_DSN` | facultatifs |

Un secret facultatif absent est remplacé par la valeur neutre `__unset__`, que l'application ignore.

**`SWARM_SSH_KNOWN_HOSTS`** épingle la clé d'hôte du serveur. Sans lui, les workflows font un `ssh-keyscan` à chaque run (vulnérable à une attaque de l'homme du milieu) et affichent un avertissement dans le résumé du job. Pour le remplir, depuis ton poste, avec une IP que tu sais être la bonne :

```bash
ssh-keyscan -t ed25519 <ip-du-vps>
```

Colle la sortie (une ligne `<ip> ssh-ed25519 AAAA...`) dans le secret. Si `SWARM_SSH_PORT` n'est pas 22, ajoute `-p <port>` (la ligne sera alors `[<ip>]:<port> ssh-ed25519 ...`).

**`GHCR_PULL_USER` / `GHCR_PULL_TOKEN`** : les images sont privées. Le serveur doit donc s'authentifier pour les télécharger. Le `GITHUB_TOKEN` d'un job échoue parfois (`User cannot be authenticated with the token provided`) et expire à la fin du job : on utilise un jeton dédié. GitHub → Settings → Developer settings → Personal access tokens → **Tokens (classic)**, scope **`read:packages`** uniquement, avec une expiration. Le déploiement télécharge les deux images avant `docker stack deploy`, avec 3 essais : un problème d'accès s'arrête là avec un message clair, sans toucher aux services en place.

**`SWARM_SECRET_SALT`** : une chaîne aléatoire (`openssl rand -hex 32`). Le suffixe de chaque secret Swarm est un HMAC-SHA256 de la valeur avec ce sel, tronqué à 8 caractères : on ne publie plus d'empreinte brute de la valeur dans les logs. Sans sel, le suffixe est l'horodatage du run (avertissement dans le résumé) : tous les secrets sont alors recréés à chaque synchronisation. Changer le sel recrée tous les secrets.

### 4. Synchroniser les secrets

**Actions > Synchroniser les secrets Swarm > Run workflow.** Pour chaque secret GitHub, le workflow crée un secret Swarm nommé `<nom>_<suffixe de 8 caractères hexadécimaux>` (les secrets Swarm sont immuables, donc une nouvelle valeur donne une nouvelle version), écrit les versions dans `~/ggdeals/secrets.env` sur le serveur et supprime les anciennes versions plus utilisées. Les valeurs passent par stdin et ne sont jamais affichées. Le log se termine par `docker secret ls` (noms seulement).

Attention : `DB_PASSWORD` et `DB_ROOT_PASSWORD` ne sont lus par MySQL qu'à la création du volume. Les changer plus tard ne change pas le mot de passe déjà enregistré dans la base.

### 5. Lancer la release

**Actions > Release et deploiement Swarm > Run workflow**, avec une version (ex. `1.0.0`). Le pipeline :

1. construit et teste (SQLite, MySQL et parcours Playwright) sur le commit choisi, puis seulement si tout est vert crée le tag git ;
2. publie `game_online_market:<version>` et `game_online_market-nginx:<version>` (et `latest`) sur GHCR ;
3. si les secrets `SWARM_SSH_*` existent, copie `docker-stack.yml` sur le serveur et lance `docker stack deploy --with-registry-auth` ;
4. attend une tâche `db` saine (MySQL met 30 à 60 s à s'initialiser au premier déploiement) et une tâche `app` saine, lance `php artisan migrate --force`, puis attend la fin de la mise à jour ;
5. `verify-rollback` tourne même si `deploy` a échoué (`always()`) : il fait `docker service rollback` pour les services déjà passés en `<version>` qui ne sont pas sains ou dont le déploiement a échoué (ex. migration en erreur). Un service resté sur l'ancienne version n'est pas « rollbacké » (ce serait reculer d'une version de trop).

**Migrations : elles doivent rester rétrocompatibles.** Elles s'exécutent après `stack deploy`, dans une tâche déjà en nouvelle version, alors que l'ancien code sert encore pendant la mise à jour `start-first`. Un conteneur one-shot lancé avant la mise à jour n'est pas fiable ici : au premier déploiement, ni le réseau overlay ni MySQL n'existent encore, et `docker run` n'a pas accès aux secrets Swarm. Règle : pas de suppression ou renommage de colonne dans la même release que le code qui cesse de l'utiliser (ajouter d'abord, retirer à la release suivante), et le nouveau code doit tolérer l'ancien schéma le temps de la migration.

Les paquets GHCR sont privés par défaut : le serveur s'authentifie avec le token du workflow (`--with-registry-auth`). Aucune action manuelle n'est nécessaire.

Le site est ensuite disponible sur `APP_URL`. Caddy est le seul point d'entrée : il publie les ports 80 et 443 en `mode: host`. Avec le routing mesh (`ingress`), Docker fait du SNAT et PHP verrait l'IP du mesh pour tous les clients, ce qui rendrait les limitations par IP (connexion, « Surprends-moi ») globales. En mode host un seul conteneur peut lier ces ports : Caddy tourne donc en 1 réplica avec `update_config.order: stop-first` (coupure de quelques secondes à chaque mise à jour de Caddy, assumée sur un seul VPS). nginx n'est plus publié : il est interne au réseau overlay, en 2 réplicas `start-first` avec rollback. Caddy pose `X-Forwarded-For/Proto/Host`, nginx les transmet à PHP-FPM et Laravel leur fait confiance (`TRUSTED_PROXIES=*` dans la stack, seul Caddy est joignable de l'extérieur) : `request()->ip()`, `isSecure()` et les URL générées (Ziggy, Inertia, Vite) sont corrects.

## Nom de domaine et HTTPS

1. Chez OVH (Web Cloud > Noms de domaine > ton domaine > Zone DNS), crée un enregistrement **A** pointant le domaine (ou un sous-domaine) vers l'IP du VPS (`139.99.88.248`). Attends la propagation DNS.
2. Dans l'environnement GitHub `production`, ajoute la variable `APP_DOMAIN` (ex. `ggdeals.example`, sans `https://`). Les ports 80 et 443 doivent être ouverts (le script `bootstrap.sh` le fait déjà).
3. Relance un déploiement. Caddy obtient seul le certificat Let's Encrypt, redirige 80 vers 443 et renouvelle automatiquement. Avec `APP_DOMAIN`, le déploiement passe `APP_URL=https://<domaine>` et `SESSION_SECURE_COOKIE=true`, et l'application envoie l'en-tête HSTS. Sans `APP_DOMAIN`, tout reste en HTTP simple sur le port 80.

Vérification :

```bash
curl -I https://<domaine>          # 200, en-tête strict-transport-security
curl -I http://<domaine>           # 308 vers https
docker service logs ggdeals_caddy  # émission du certificat, erreurs ACME
```

Le déploiement n'attend pas le certificat (seulement le démarrage de Caddy) : s'il tarde, regarder les logs ci-dessus (DNS pas encore propagé, port 80 bloqué).

**Le volume `caddy_data` contient les certificats et la clé de compte ACME : ne jamais le supprimer** (`docker stack rm` le conserve, pas `docker volume rm`). Let's Encrypt limite le nombre d'émissions par domaine : perdre le volume obligerait à en redemander.

Webhook Stripe : l'URL à déclarer dans le dashboard Stripe est `https://<domaine>/stripe/webhook`.

## E-mails

Les e-mails (mot de passe oublié, ventes) partent par [Resend](https://resend.com), offre gratuite : 100 par jour, 3 000 par mois.

1. Dans Resend, ajoute le domaine `mail.<domaine>`, puis copie les enregistrements DNS affichés dans la zone DNS OVH. Attends le statut « Verified ».
2. Crée une clé API avec le droit **Sending access** seulement, limitée à ce domaine.
3. Dans l'environnement GitHub `production`, mets la clé dans le secret `MAIL_PASSWORD` et ajoute les variables :

| Variable | Valeur |
| --- | --- |
| `MAIL_HOST` | `smtp.resend.com` |
| `MAIL_PORT` | `587` |
| `MAIL_USERNAME` | `resend` |
| `MAIL_FROM_ADDRESS` | `no-reply@mail.<domaine>` |

4. Lance **Synchroniser les secrets Swarm**, puis un déploiement.

L'envoi passe par le service `worker`. Si un e-mail n'arrive pas : `docker service logs ggdeals_worker`, puis la page **Emails** de Resend.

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

La mise à jour des services `app` utilise `start-first` (Caddy : `stop-first`, voir plus haut) : la nouvelle tâche démarre et doit être saine avant que l'ancienne s'arrête. Si elle échoue, `failure_action: rollback` ramène la version précédente automatiquement.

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
VERSION=0.0.0 APP_URL=http://localhost APP_DOMAIN=ggdeals.example APP_KEY_VERSION=x DB_PASSWORD_VERSION=x \
DB_ROOT_PASSWORD_VERSION=x STRIPE_SECRET_VERSION=x STRIPE_WEBHOOK_SECRET_VERSION=x \
RAWG_API_KEY_VERSION=x MAIL_PASSWORD_VERSION=x SENTRY_LARAVEL_DSN_VERSION=x \
docker compose -f docker-stack.yml config -q
```

Ne lance pas `docker swarm init` ni `docker stack deploy` sur ton poste : ça modifierait ton Docker Desktop.
