#!/usr/bin/env bash
# SkyGo MariaDB backup — logical dump, timestamped, rotated.
# Usage: ops/scripts/backup.sh [output_dir]
# Env: DB_HOST DB_PORT DB_USER DB_PASS DB_NAME (defaults match dev).
set -euo pipefail

DB_HOST="${DB_HOST:-127.0.0.1}"
DB_PORT="${DB_PORT:-3306}"
DB_USER="${DB_USER:-root}"
DB_PASS="${DB_PASS:-}"
DB_NAME="${DB_NAME:-flight}"
OUT_DIR="${1:-backups}"
KEEP="${BACKUP_KEEP:-14}"

mkdir -p "$OUT_DIR"
STAMP="$(date +%Y%m%d_%H%M%S)"
FILE="$OUT_DIR/${DB_NAME}_${STAMP}.sql.gz"

echo "==> dumping ${DB_NAME}@${DB_HOST}:${DB_PORT} -> ${FILE}"
mysqldump \
  --host="$DB_HOST" --port="$DB_PORT" --user="$DB_USER" \
  ${DB_PASS:+--password="$DB_PASS"} \
  --single-transaction --routines --events --triggers \
  --hex-blob --default-character-set=utf8mb4 \
  "$DB_NAME" | gzip -9 > "$FILE"

BYTES="$(stat -c%s "$FILE" 2>/dev/null || stat -f%z "$FILE")"
echo "==> wrote ${FILE} (${BYTES} bytes)"

# rotate — keep newest $KEEP
ls -1t "$OUT_DIR"/${DB_NAME}_*.sql.gz | tail -n "+$((KEEP + 1))" | while read -r old; do
  echo "==> rotating ${old}"
  rm -f "$old"
done
echo "==> backup complete"
