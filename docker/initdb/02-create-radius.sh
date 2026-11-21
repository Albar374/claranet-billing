#!/bin/bash
# Dijalankan OTOMATIS oleh image MariaDB hanya saat volume DB masih kosong (instalasi baru).
# Membuat database & user FreeRADIUS lalu memuat skema standar FreeRADIUS 3.2 + userinfo.
# Untuk server yang DB-nya sudah ada, jalankan: make radius-init
set -e
RADIUS_DB_NAME="${RADIUS_DB_NAME:-radius}"
RADIUS_DB_USER="${RADIUS_DB_USER:-radius}"
if [ -z "${RADIUS_DB_PASSWORD:-}" ]; then
  echo "[initdb] RADIUS_DB_PASSWORD kosong — lewati pembuatan database RADIUS."
  exit 0
fi
mariadb -uroot -p"${MARIADB_ROOT_PASSWORD}" <<SQL
CREATE DATABASE IF NOT EXISTS \`${RADIUS_DB_NAME}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS '${RADIUS_DB_USER}'@'%' IDENTIFIED BY '${RADIUS_DB_PASSWORD}';
ALTER USER '${RADIUS_DB_USER}'@'%' IDENTIFIED BY '${RADIUS_DB_PASSWORD}';
GRANT ALL PRIVILEGES ON \`${RADIUS_DB_NAME}\`.* TO '${RADIUS_DB_USER}'@'%';
FLUSH PRIVILEGES;
SQL
for f in /docker-entrypoint-initdb.d/radius-schema/*.sql; do
  echo "[initdb] memuat $f"
  mariadb -uroot -p"${MARIADB_ROOT_PASSWORD}" "${RADIUS_DB_NAME}" < "$f"
done
