#!/usr/bin/env bash
# Execute SUR le serveur par le workflow release. Variable attendue : VERSION.
# Verifie l'image de chaque service applicatif et revient en arriere si besoin.
# DEPLOY_RESULT (facultatif) : resultat du job deploy (success, failure...).
#
# Rollback seulement si le service tourne DEJA en $VERSION mais n'est pas sain
# (mise a jour en pause/en cours) ou si le deploiement a echoue apres la mise a
# jour (ex. migration en erreur). Si le service est reste sur une autre version
# (deploiement avorte avant le stack deploy, ou rollback Swarm deja fait), on ne
# rollback pas : ce serait revenir a la version d'AVANT l'ancienne.
set -uo pipefail
DEPLOY_RESULT="${DEPLOY_RESULT:-success}"

STACK=ggdeals
APP_IMAGE="ghcr.io/wilbour74/game_online_market:${VERSION}"
NGINX_IMAGE="ghcr.io/wilbour74/game_online_market-nginx:${VERSION}"
FAILED=0

sleep 10
for svc in app worker scheduler nginx caddy; do
    name="${STACK}_${svc}"
    expected="$APP_IMAGE"
    [ "$svc" = "nginx" ] && expected="$NGINX_IMAGE"
    # Caddy a une version figee dans la stack, independante de $VERSION.
    if [ "$svc" = "caddy" ]; then
        expected=$(docker service inspect "$name" --format '{{.Spec.TaskTemplate.ContainerSpec.Image}}')
        expected="${expected%%@*}"
    fi

    deployed=$(docker service inspect "$name" --format '{{.Spec.TaskTemplate.ContainerSpec.Image}}')
    state=$(docker service inspect "$name" --format '{{if .UpdateStatus}}{{.UpdateStatus.State}}{{end}}')
    echo "$name : attendu $expected | deploye ${deployed%%@*} | etat $state"

    case "$state" in
        rollback_started|rollback_completed)
            echo "$name : Swarm a deja fait le rollback automatique." >&2
            FAILED=1
            continue ;;
    esac

    if [ "${deployed%%@*}" != "$expected" ]; then
        echo "$name : toujours sur ${deployed%%@*}, la mise a jour n'a pas eu lieu (pas de rollback)." >&2
        FAILED=1
    elif [ "$state" = "updating" ] || [ "$state" = "paused" ] || [ "$DEPLOY_RESULT" != "success" ]; then
        echo "$name : mise a jour non terminee ($state) ou deploiement en echec ($DEPLOY_RESULT), rollback." >&2
        docker service rollback "$name"
        FAILED=1
    fi
done

docker stack services "$STACK"
exit "$FAILED"
