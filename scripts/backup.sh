#!/usr/bin/env bash
# Sauvegarde horodatée de la base MariaDB, avec rotation (7 dernières par défaut).
#
#   ./scripts/backup.sh                         # base de prod (projet-devops-prod)
#   PROJECT=projet_devops ./scripts/backup.sh   # base de dev locale
#
# Variables : PROJECT (projet compose), BACKUP_DIR (défaut : ./backups), KEEP (défaut : 7)
#
# Planification Linux / WSL (crontab -e), tous les jours à 2 h :
#   0 2 * * * /chemin/vers/Projet_DevOps/scripts/backup.sh >> /var/log/projet-devops-backup.log 2>&1
# Planification Windows (Planificateur de tâches) : voir docs/exploitation.md
#
# Aucun mot de passe ici : le dump s'exécute DANS le conteneur, avec les
# identifiants que ce conteneur a déjà reçus (MARIADB_USER / MARIADB_PASSWORD).
set -euo pipefail

PROJECT="${PROJECT:-projet-devops-prod}"
BACKUP_DIR="${BACKUP_DIR:-$(cd "$(dirname "$0")/.." && pwd)/backups}"
KEEP="${KEEP:-7}"

log() { echo "[$(date '+%Y-%m-%d %H:%M:%S')] $*"; }

container="$(docker ps -q \
  --filter "label=com.docker.compose.project=${PROJECT}" \
  --filter "label=com.docker.compose.service=db")"
if [ -z "$container" ]; then
  log "ERREUR : aucun conteneur db en marche pour le projet « ${PROJECT} »."
  exit 1
fi

mkdir -p "$BACKUP_DIR"
file="${BACKUP_DIR}/${PROJECT}_task_db_$(date +%Y%m%d-%H%M%S).sql.gz"
tmp="${file}.part"
trap 'rm -f "$tmp"' EXIT   # pas de fichier à moitié écrit en cas d'échec

log "Sauvegarde de ${PROJECT} → ${file}"
# --single-transaction : copie cohérente sans bloquer l'application (InnoDB)
docker exec "$container" sh -c 'MYSQL_PWD="$MARIADB_PASSWORD" exec mariadb-dump \
    --user="$MARIADB_USER" --single-transaction --no-tablespaces \
    --routines --triggers "$MARIADB_DATABASE"' | gzip -9 > "$tmp"

# Vérifications : archive lisible et dump allé jusqu'au bout
gzip -t "$tmp"
if ! gzip -dc "$tmp" | tail -n 1 | grep -q "Dump completed"; then
  log "ERREUR : dump incomplet."
  exit 1
fi
mv "$tmp" "$file"
log "OK : $(du -h "$file" | cut -f1)"

# Rotation : on garde les ${KEEP} plus récentes
mapfile -t old < <(ls -1t "${BACKUP_DIR}/${PROJECT}"_task_db_*.sql.gz | tail -n +"$((KEEP + 1))")
if [ "${#old[@]}" -gt 0 ]; then
  rm -f -- "${old[@]}"
  log "Rotation : ${#old[@]} ancienne(s) sauvegarde(s) supprimée(s)."
fi
log "Sauvegardes conservées : $(ls -1 "${BACKUP_DIR}/${PROJECT}"_task_db_*.sql.gz | wc -l)/${KEEP}"
