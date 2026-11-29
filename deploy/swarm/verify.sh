#!/usr/bin/env bash
# Execute SUR le serveur par le workflow release. Variable attendue : VERSION.
# Verifie l'image de chaque service applicatif et revient en arriere si besoin.
set -uo pipefail

STACK=ggdeals
APP_IMAGE="ghcr.io/wilbour74/game_online_market:${VERSION}"
NGINX_IMAGE="ghcr.io/wilbour74/game_online_market-nginx:${VERSION}"
FAILED=0

sleep 10
for svc in app worker scheduler nginx; do
    name="${STACK}_${svc}"
    expected="$APP_IMAGE"
    [ "$svc" = "nginx" ] && expected="$NGINX_IMAGE"

    deployed=$(docker service inspect "$name" --format '{{.Spec.TaskTemplate.ContainerSpec.Image}}')
    state=$(docker service inspect "$name" --format '{{if .UpdateStatus}}{{.UpdateStatus.State}}{{end}}')
    echo "$name : attendu $expected | deploye ${deployed%%@*} | etat $state"

    case "$state" in
        rollback_started|rollback_completed)
            echo "$name : Swarm a deja fait le rollback automatique." >&2
            FAILED=1
            continue ;;
    esac

    if [ "${deployed%%@*}" != "$expected" ] || [ "$state" = "paused" ]; then
        echo "$name : version incorrecte ou mise a jour en pause, rollback." >&2
        docker service rollback "$name"
        FAILED=1
    fi
done

docker stack services "$STACK"
exit "$FAILED"
