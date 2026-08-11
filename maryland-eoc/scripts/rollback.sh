#!/usr/bin/env bash
set -euo pipefail

DEPLOY_PATH="${DEPLOY_PATH:-/var/www/html/dashbord}"
BACKUP_ROOT="${BACKUP_ROOT:-${DEPLOY_PATH%/}-deploy-backups}"

mapfile -t RELEASES < <(find "$BACKUP_ROOT" -mindepth 1 -maxdepth 1 -type d -printf '%f\n' | sort -r)

if (( ${#RELEASES[@]} == 0 )); then
  echo "No backups found in $BACKUP_ROOT" >&2
  exit 1
fi

printf 'Available backups:\n'
for i in "${!RELEASES[@]}"; do
  printf '  %d) %s\n' "$((i + 1))" "${RELEASES[$i]}"
done

read -r -p "Select backup number: " selection
if ! [[ "$selection" =~ ^[0-9]+$ ]] || (( selection < 1 || selection > ${#RELEASES[@]} )); then
  echo "Invalid selection." >&2
  exit 1
fi

SOURCE="$BACKUP_ROOT/${RELEASES[$((selection - 1))]}"
rsync -a --delete-delay \
  --exclude='config.php' \
  --exclude='.env' \
  --exclude='.env.*' \
  --exclude='storage/logs/' \
  --exclude='storage/cache/' \
  --exclude='storage/tmp/' \
  "$SOURCE/" "$DEPLOY_PATH/"

echo "Restored ${RELEASES[$((selection - 1))]} to $DEPLOY_PATH"
