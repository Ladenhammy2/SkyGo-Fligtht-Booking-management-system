#!/usr/bin/env bash
# SkyGo MariaDB restore — restores a backup file into a scratch DB for the
# timed restore drill, or into DB_NAME with --force for a real restore.
#
# Drill (safe — restores to ${DB_NAME}_restore_check):
#   ops/scripts/restore.sh backups/flight_20261215_120000.sql.gz
# Real restore (DESTRUCTIVE — drops + recreates DB_NAME):
#   ops/scripts/restore.sh backups/flight_20261215_120000.sql.gz --force
set -euo pipefail

DB_HOST="${DB_HOST:-127.0.0.1}"
DB_PORT="${DB_PORT:-3306}"
DB_USER="${DB_USER:-root}"
DB_PASS="${DB_PASS:-}"
DB_NAME="${DB_NAME:-flight}"

FILE="${1:?usage: restore.sh <backup.sql.gz> [--force]}"
FORCE="${2:-}"

[ -f "$FILE" ] || { echo "backup not found: $FILE"; exit 1; }

MYSQL_ARGS=(--host="$DB_HOST" --port="$DB_PORT" --user="$DB_USER")
[ -n "$DB_PASS" ] && MYSQL_ARGS+=(--password="$DB_PASS")

if [ "$FORCE" = "--force" ]; then
  TARGET="$DB_NAME"
  echo "==> REAL restore into ${TARGET} — dropping first (Ctrl-C in 5s to abort)"
  sleep 5
else
  TARGET="${DB_NAME}_restore_check"
  echo "==> drill restore into ${TARGET} (source untouched)"
fi

START="$(date +%s)"
mysql "${MYSQL_ARGS[@]}" -e "DROP DATABASE IF EXISTS \`${TARGET}\`; CREATE DATABASE \`${TARGET}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
gunzip -c "$FILE" | mysql "${MYSQL_ARGS[@]}" "$TARGET"
ELAPSED="$(($(date +%s) - START))"

TABLES="$(mysql "${MYSQL_ARGS[@]}" -N -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='${TARGET}';")"
ROWS="$(mysql "${MYSQL_ARGS[@]}" -N -e "SELECT COUNT(*) FROM ${TARGET}.bookings;" 2>/dev/null || echo n/a)"
echo "==> restore complete in ${ELAPSED}s — ${TABLES} tables, bookings=${ROWS}"
echo "    drill target '${TARGET}' can be dropped: mysql -e 'DROP DATABASE ${TARGET}'"
