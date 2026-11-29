#!/usr/bin/env bash
# Installation du serveur (Ubuntu 24.04) : Docker Engine, Swarm, pare-feu.
# A lancer UNE fois sur le VPS : sudo bash bootstrap.sh
# Idempotent : on peut le relancer sans risque.
set -euo pipefail

if [ "$(id -u)" -ne 0 ]; then
    echo "Lance ce script avec sudo : sudo bash $0" >&2
    exit 1
fi

# Utilisateur qui utilisera Docker (celui qui a lance sudo, sinon ubuntu).
TARGET_USER="${SUDO_USER:-ubuntu}"
TARGET_HOME=$(getent passwd "$TARGET_USER" | cut -d: -f6)

echo "==> Docker Engine (depot officiel)"
if ! command -v docker >/dev/null 2>&1; then
    apt-get update
    apt-get install -y ca-certificates curl
    install -m 0755 -d /etc/apt/keyrings
    curl -fsSL https://download.docker.com/linux/ubuntu/gpg -o /etc/apt/keyrings/docker.asc
    chmod a+r /etc/apt/keyrings/docker.asc
    echo "deb [arch=$(dpkg --print-architecture) signed-by=/etc/apt/keyrings/docker.asc] https://download.docker.com/linux/ubuntu $(. /etc/os-release && echo "$VERSION_CODENAME") stable" \
        > /etc/apt/sources.list.d/docker.list
    apt-get update
    apt-get install -y docker-ce docker-ce-cli containerd.io docker-buildx-plugin docker-compose-plugin
fi
systemctl enable --now docker

echo "==> Utilisateur $TARGET_USER dans le groupe docker"
usermod -aG docker "$TARGET_USER"

echo "==> Docker Swarm"
if [ "$(docker info --format '{{.Swarm.LocalNodeState}}')" != "active" ]; then
    ADVERTISE_ADDR="${ADVERTISE_ADDR:-$(hostname -I | awk '{print $1}')}"
    docker swarm init --advertise-addr "$ADVERTISE_ADDR"
else
    echo "Swarm deja initialise."
fi

echo "==> Pare-feu ufw (SSH d'abord, pour ne pas se couper l'acces)"
apt-get install -y ufw
ufw allow 22/tcp
ufw allow 80/tcp
ufw allow 443/tcp
ufw --force enable
ufw status verbose

echo "==> Dossier de deploiement"
install -d -o "$TARGET_USER" -g "$TARGET_USER" -m 0700 "$TARGET_HOME/ggdeals"

echo
echo "Termine. Deconnecte-toi puis reconnecte-toi pour que le groupe docker soit pris en compte."
docker node ls
