#!/bin/bash
# =============================================================
# ONU Sync Service — Shell Script
# Jalankan: bash scripts/onu-service.sh [interval_detik] [olt_id]
# Contoh  : bash scripts/onu-service.sh 300
#           bash scripts/onu-service.sh 300 2   (hanya OLT id=2)
# =============================================================

# ─── Konfigurasi ─────────────────────────────────────────────
APP_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
LOG_FILE="$APP_DIR/storage/logs/onu-service.log"
PID_FILE="/var/run/onu-sync.pid"

# Deteksi PHP: coba AAPanel dulu, lalu system PHP
if [ -f "/www/server/php/82/bin/php" ]; then
    PHP="/www/server/php/82/bin/php"
elif [ -f "/www/server/php/81/bin/php" ]; then
    PHP="/www/server/php/81/bin/php"
elif [ -f "/www/server/php/80/bin/php" ]; then
    PHP="/www/server/php/80/bin/php"
else
    PHP=$(which php)
fi

ARTISAN="$APP_DIR/artisan"
INTERVAL="${1:-300}"
OLT_ID="${2:-}"
# ─────────────────────────────────────────────────────────────

log() {
    echo "[$(date '+%Y-%m-%d %H:%M:%S')] $1" | tee -a "$LOG_FILE"
}

# Buat log dir jika belum ada
mkdir -p "$(dirname "$LOG_FILE")"

log "========================================================"
log " ONU Sync Service Dimulai"
log " PHP     : $PHP"
log " App Dir : $APP_DIR"
log " Interval: ${INTERVAL} detik"
[ -n "$OLT_ID" ] && log " OLT ID  : $OLT_ID"
log "========================================================"

# Simpan PID
echo $$ > "$PID_FILE"

cleanup() {
    log "Service dihentikan (PID: $$)"
    rm -f "$PID_FILE"
    exit 0
}
trap cleanup SIGTERM SIGINT

while true; do
    log "Mulai sync ONU..."

    if [ -n "$OLT_ID" ]; then
        "$PHP" "$ARTISAN" onu:sync --olt="$OLT_ID" >> "$LOG_FILE" 2>&1
    else
        "$PHP" "$ARTISAN" onu:sync >> "$LOG_FILE" 2>&1
    fi

    STATUS=$?
    if [ $STATUS -eq 0 ]; then
        log "Sync selesai. Menunggu ${INTERVAL} detik..."
    else
        log "Sync gagal (exit code $STATUS). Retry dalam ${INTERVAL} detik..."
    fi

    sleep "$INTERVAL"
done
