#!/usr/bin/env bash
# Execute SUR le serveur par le workflow release (envoye via ssh 'bash -s').
# Variables attendues : VERSION, APP_URL, GHCR_ACTOR, GHCR_TOKEN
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
export VERSION APP_URL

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

echo "==> Migrations"
docker exec "$CONTAINER" entrypoint.sh php artisan migrate --force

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
