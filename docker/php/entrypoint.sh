#!/bin/sh
# Entrypoint de production.
# 1. Lit les secrets Swarm (/run/secrets/<nom>) et les exporte en variable
#    d'environnement (nom en MAJUSCULES : app_key -> APP_KEY).
# 2. Met en cache config / routes / vues.
# 3. Lance la commande (php-fpm, queue:work, schedule:work...).
set -e

SECRETS_DIR="${SECRETS_DIR:-/run/secrets}"

if [ -d "$SECRETS_DIR" ]; then
    for file in "$SECRETS_DIR"/*; do
        [ -f "$file" ] || continue
        name=$(basename "$file" | tr '[:lower:]' '[:upper:]')
        value=$(cat "$file")
        # Secret facultatif non renseigne dans GitHub : on ne l'exporte pas.
        [ "$value" = "__unset__" ] && continue
        export "$name=$value"
    done
fi

cd /var/www

if [ "${SKIP_LARAVEL_CACHE:-0}" != "1" ] && [ -f artisan ]; then
    php artisan config:cache
    php artisan route:cache
    php artisan view:cache
fi

exec "$@"
