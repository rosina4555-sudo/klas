#!/usr/bin/env bash
# Starts a project-local MariaDB on 127.0.0.1:3307 (data in server/storage/mysql).
# Usage: bash scripts/db.sh
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
DATA="$ROOT/server/storage/mysql"
SOCK="$ROOT/server/storage/mysql.sock"
PID="$ROOT/server/storage/mysql.pid"
LOG="$ROOT/server/storage/mysql-error.log"
PORT="${DB_PORT:-3307}"

if [ -f "$PID" ] && kill -0 "$(cat "$PID")" 2>/dev/null; then
  echo "Local database is already running on port $PORT."
  exit 0
fi

if [ ! -d "$DATA/mysql" ]; then
  echo "Initialising data directory..."
  mariadb-install-db --datadir="$DATA" --auth-root-authentication-method=normal --skip-test-db >/dev/null
fi

setsid mariadbd --no-defaults --datadir="$DATA" --port="$PORT" --bind-address=127.0.0.1 \
  --socket="$SOCK" --pid-file="$PID" --skip-log-bin --log-error="$LOG" </dev/null >/dev/null 2>&1 &

for _ in $(seq 1 30); do
  if mariadb --protocol=TCP -h127.0.0.1 -P"$PORT" -uroot -e "SELECT 1" >/dev/null 2>&1; then
    mariadb --protocol=TCP -h127.0.0.1 -P"$PORT" -uroot \
      -e "CREATE DATABASE IF NOT EXISTS \`${DB_NAME:-portal}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
    echo "Local database is ready on port $PORT."
    exit 0
  fi
  sleep 0.5
done

echo "Database did not start. See $LOG" >&2
exit 1
