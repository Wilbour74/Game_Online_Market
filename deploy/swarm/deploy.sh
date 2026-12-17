#!/usr/bin/env bash
# Execute SUR le serveur par le workflow release (envoye via ssh 'bash -s').
# Variables attendues : VERSION, APP_URL, GHCR_ACTOR, GHCR_TOKEN
# Facultatives : OLLAMA_MODEL (defaut llama3.2:1b), APP_DOMAIN (HTTPS Let's Encrypt via Caddy ; vide = HTTP simple)
# Prerequis : ~/ggdeals/docker-stack.yml et ~/ggdeals/secrets.env
set -euo pipefail

STACK=ggdeals
cd "$HOME/ggdeals"

echo "$GHCR_TOKEN" | docker login ghcr.io -u "$GHCR_ACTOR" --password-stdin

# Versions des secrets Swarm (ecrites par le workflow sync-secrets).
set -a
# shellcheck disable=SC1091
. ./secrets.env
set +a
APP_DOMAIN="${APP_DOMAIN:-}"
if [ -n "$APP_DOMAIN" ]; then
    export SESSION_SECURE_COOKIE=true
else
    export SESSION_SECURE_COOKIE=false
fi
export VERSION APP_URL APP_DOMAIN OLLAMA_MODEL
export UMAMI_WEBSITE_ID="${UMAMI_WEBSITE_ID:-}" UMAMI_SCRIPT_URL="${UMAMI_SCRIPT_URL:-https://cloud.umami.is/script.js}" UMAMI_DOMAINS="${UMAMI_DOMAINS:-}"
# Vides : docker-stack.yml applique ses valeurs par defaut (aucun e-mail ne part).
export MAIL_HOST="${MAIL_HOST:-}" MAIL_PORT="${MAIL_PORT:-}" MAIL_USERNAME="${MAIL_USERNAME:-}" MAIL_FROM_ADDRESS="${MAIL_FROM_ADDRESS:-}"

# Images telechargees AVANT la mise a jour : un probleme d'acces a GHCR
# s'arrete ici avec un message clair, sans toucher aux services en place.
for image in "ghcr.io/wilbour74/game_online_market:${VERSION}" "ghcr.io/wilbour74/game_online_market-nginx:${VERSION}"; do
    pulled=""
    for attempt in 1 2 3; do
        if docker pull -q "$image" >/dev/null; then pulled=1; break; fi
        echo "Echec du telechargement de $image (essai $attempt/3)." >&2
        sleep $((attempt * 10))
    done
    if [ -z "$pulled" ]; then
        echo "Impossible de telecharger $image depuis GHCR : verifie GHCR_PULL_USER / GHCR_PULL_TOKEN (read:packages)." >&2
        exit 1
    fi
    echo "Image prete : $image"
done

echo "==> docker stack deploy ($VERSION)"
docker stack deploy --with-registry-auth --prune -c docker-stack.yml "$STACK"

echo "==> Attente d'une tache app en $VERSION"
CONTAINER=""
for _ in $(seq 1 60); do
    CONTAINER=$(docker ps --filter "name=${STACK}_app\." --filter "status=running" \
        --filter "health=healthy" --format '{{.ID}} {{.Image}}' \
        | awk -v img="ghcr.io/wilbour74/game_online_market:${VERSION}" 'index($2, img) == 1 {print $1; exit}')
    [ -n "$CONTAINER" ] && break
    sleep 5
done
if [ -z "$CONTAINER" ]; then
    echo "Aucune tache app saine en $VERSION apres 5 min." >&2
    exit 1
fi

# Caddy : on attend sa tache, pas le certificat (Let's Encrypt peut mettre un
# peu de temps ; Caddy reessaie seul).
echo "==> Attente de Caddy"
CADDY_READY=""
for _ in $(seq 1 24); do
    CADDY_READY=$(docker ps --filter "name=${STACK}_caddy\." --filter "status=running" --format '{{.ID}}' | head -n1)
    [ -n "$CADDY_READY" ] && break
    sleep 5
done
[ -n "$CADDY_READY" ] || echo "Caddy pas encore demarre apres 2 min (non bloquant, voir docker service logs ${STACK}_caddy)." >&2

# Au premier deploiement MySQL met 30 a 60 s a s'initialiser : le healthcheck de
# l'app (port 9000) ne le couvre pas, on attend donc une tache db saine.
echo "==> Attente de MySQL (tache ${STACK}_db saine)"
DB_READY=""
for _ in $(seq 1 60); do
    DB_READY=$(docker ps --filter "name=${STACK}_db\." --filter "status=running"         --filter "health=healthy" --format '{{.ID}}' | head -n1)
    [ -n "$DB_READY" ] && break
    sleep 5
done
if [ -z "$DB_READY" ]; then
    echo "MySQL pas sain apres 5 min." >&2
    exit 1
fi

# Les migrations tournent apres le nouveau code (l'ancien code sert encore pendant
# la mise a jour start-first) : elles doivent rester retrocompatibles (voir la doc).
echo "==> Migrations"
docker exec "$CONTAINER" entrypoint.sh php artisan migrate --force

# Conseiller IA : tags RAWG (zombies, co-op...) des jeux qui ne les ont pas
# encore. Ne fait rien quand tous les jeux les ont. Non bloquant : sans tags
# (RAWG absent ou sans cle), le conseiller marche comme avant.
echo "==> Tags RAWG des jeux"
docker exec "$CONTAINER" entrypoint.sh php artisan games:tags \
    || echo "Recuperation des tags RAWG incomplete (non bloquant)." >&2

# Conseiller IA : le modele Ollama est telecharge une fois dans le volume
# ollama_data. Non bloquant : sans modele, le site marche et le conseiller
# affiche un message d'indisponibilite.
OLLAMA_MODEL="${OLLAMA_MODEL:-llama3.2:1b}"
echo "==> Modele Ollama ($OLLAMA_MODEL)"
OLLAMA_CONTAINER=""
for _ in $(seq 1 24); do
    OLLAMA_CONTAINER=$(docker ps --filter "name=${STACK}_ollama\." --filter "status=running" --format '{{.ID}}' | head -n1)
    [ -n "$OLLAMA_CONTAINER" ] && break
    sleep 5
done
if [ -n "$OLLAMA_CONTAINER" ]; then
    if docker exec "$OLLAMA_CONTAINER" ollama pull "$OLLAMA_MODEL" >/dev/null; then
        echo "Modele pret : $OLLAMA_MODEL"
        # Prechauffage : le modele est charge en memoire maintenant (gardé 24 h,
        # OLLAMA_KEEP_ALIVE), pas a la premiere question d'un visiteur.
        docker exec "$OLLAMA_CONTAINER" ollama run "$OLLAMA_MODEL" "Reponds juste OK." >/dev/null 2>&1 \
            && echo "Modele charge en memoire." \
            || echo "Prechauffage du modele en echec (non bloquant)." >&2
    else
        echo "Telechargement du modele $OLLAMA_MODEL en echec (non bloquant)." >&2
    fi
else
    echo "Ollama pas demarre apres 2 min (non bloquant)." >&2
fi

echo "==> Attente de la fin de la mise a jour des services"
for _ in $(seq 1 60); do
    PENDING=0
    for svc in $(docker stack services "$STACK" --format '{{.Name}}'); do
        STATE=$(docker service inspect "$svc" --format '{{if .UpdateStatus}}{{.UpdateStatus.State}}{{end}}')
        REPLICAS=$(docker service ls --filter "name=$svc" --format '{{.Replicas}}' | head -n1)
        case "$STATE" in
            rollback_started|rollback_completed|paused)
                echo "Service $svc en etat $STATE." >&2
                exit 1 ;;
            updating) PENDING=1 ;;
        esac
        [ "${REPLICAS%%/*}" = "${REPLICAS##*/}" ] || PENDING=1
    done
    [ "$PENDING" -eq 0 ] && break
    sleep 5
done
[ "$PENDING" -eq 0 ] || { echo "Mise a jour non terminee apres 5 min." >&2; exit 1; }

docker stack services "$STACK"
