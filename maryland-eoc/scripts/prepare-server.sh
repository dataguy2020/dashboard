#!/usr/bin/env bash
set -euo pipefail

DEPLOY_USER="${DEPLOY_USER:-michael}"
DEPLOY_GROUP="${DEPLOY_GROUP:-www-data}"
DEPLOY_PATH="${DEPLOY_PATH:-/var/www/html/dashboard}"
BACKUP_ROOT="${DEPLOY_PATH%/}-deploy-backups"

if [[ ${EUID} -ne 0 ]]; then
  echo "Run this script as root or with sudo." >&2
  exit 1
fi

apt-get update
apt-get install -y git rsync curl php-cli php-mysql
mkdir -p "$DEPLOY_PATH" "$BACKUP_ROOT"
chown -R "$DEPLOY_USER:$DEPLOY_GROUP" "$DEPLOY_PATH" "$BACKUP_ROOT"
find "$DEPLOY_PATH" -type d -exec chmod 755 {} +
find "$DEPLOY_PATH" -type f -exec chmod 644 {} +

echo "Prepared $DEPLOY_PATH for GitLab deployment as $DEPLOY_USER."
