#!/bin/sh
# Jalankan FreeRADIUS + pantau tabel `nas`. FreeRADIUS hanya membaca daftar NAS saat start,
# jadi bila NAS ditambah/diubah/dihapus dari aplikasi, proses di-restart otomatis (≤60 detik).
set -u
: "${RADIUS_DB_HOST:=db}" "${RADIUS_DB_PORT:=3306}" "${RADIUS_DB_NAME:=radius}" "${RADIUS_DB_USER:=radius}"
export RADIUS_DB_HOST RADIUS_DB_PORT RADIUS_DB_NAME RADIUS_DB_USER
if [ -z "${RADIUS_DB_PASSWORD:-}" ]; then
  echo "[radius] RADIUS_DB_PASSWORD kosong — isi di .env lalu jalankan ulang."; exit 1
fi

q() {
  mariadb -h"$RADIUS_DB_HOST" -P"$RADIUS_DB_PORT" -u"$RADIUS_DB_USER" -p"$RADIUS_DB_PASSWORD" \
          -N -B "$RADIUS_DB_NAME" -e "$1" 2>/dev/null
}
nas_hash() {
  q "SELECT MD5(IFNULL(GROUP_CONCAT(CONCAT_WS('|',id,nasname,shortname,type,secret,server) ORDER BY id SEPARATOR ';'),'')) FROM nas"
}

echo "[radius] menunggu database ${RADIUS_DB_HOST}:${RADIUS_DB_PORT}/${RADIUS_DB_NAME} ..."
i=0
until q "SELECT 1" >/dev/null; do
  i=$((i+1)); [ "$i" -ge 60 ] && { echo "[radius] database tidak bisa dijangkau"; exit 1; }
  sleep 2
done

PID=""
stop() { [ -n "$PID" ] && kill "$PID" 2>/dev/null && wait "$PID" 2>/dev/null; PID=""; }
trap 'stop; exit 0' TERM INT

start() {
  freeradius -f -l stdout &
  PID=$!
  echo "[radius] FreeRADIUS berjalan (pid $PID)"
}

LAST="$(nas_hash)"
start
while true; do
  sleep 60 &
  wait $!
  if ! kill -0 "$PID" 2>/dev/null; then
    echo "[radius] FreeRADIUS berhenti — keluar agar Docker me-restart container"
    exit 1
  fi
  NOW="$(nas_hash)"
  if [ -n "$NOW" ] && [ "$NOW" != "$LAST" ]; then
    echo "[radius] daftar NAS berubah — restart FreeRADIUS"
    stop; LAST="$NOW"; start
  fi
done
