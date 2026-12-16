#!/usr/bin/env bash
# Restaure une sauvegarde produite par backup.sh. ÉCRASE les données actuelles.
#
#   ./scripts/restore.sh backups/projet-devops-prod_task_db_20261216-020000.sql.gz --yes
#   PROJECT=projet_devops ./scripts/restore.sh <fichier> --yes   # base de dev
set -euo pipefail

PROJECT="${PROJECT:-projet-devops-prod}"
file="${1:-}"
if [ -z "$file" ] || [ ! -f "$file" ] || [ "${2:-}" != "--yes" ]; then
  echo "Usage : $0 <sauvegarde.sql.gz> --yes   (écrase la base du projet ${PROJECT})"
  exit 1
fi

container="$(docker ps -q \
  --filter "label=com.docker.compose.project=${PROJECT}" \
  --filter "label=com.docker.compose.service=db")"
[ -n "$container" ] || { echo "ERREUR : aucun conteneur db pour ${PROJECT}."; exit 1; }

gzip -t "$file"
echo "Restauration de ${file} dans ${PROJECT}…"
gzip -dc "$file" | docker exec -i "$container" sh -c \
  'MYSQL_PWD="$MARIADB_PASSWORD" exec mariadb --user="$MARIADB_USER" "$MARIADB_DATABASE"'
echo "OK : restauration terminée."
