#!/bin/bash
# =============================================================
# Installer ONU Sync Service untuk Ubuntu / AAPanel
# Jalankan sebagai root: sudo bash scripts/install-onu-service.sh
#
# Opsi:
#   --method=systemd     Install sebagai systemd service (Ubuntu)
#   --method=supervisor  Install via Supervisor (AAPanel)
#   --method=cron        Install via crontab (paling sederhana)
#   --app-dir=/path      Path project (default: /www/wwwroot/billing)
#   --php=/path/php      Path ke PHP binary
#   --interval=300       Interval sync dalam detik
#   --user=www-data      User yang menjalankan service
# =============================================================

set -e

# ─── Default nilai ────────────────────────────────────────────
METHOD="supervisor"
APP_DIR="/www/wwwroot/billing"
INTERVAL=300
RUN_USER="www-data"

# Deteksi PHP otomatis
if [ -f "/www/server/php/82/bin/php" ]; then
    PHP_BIN="/www/server/php/82/bin/php"
elif [ -f "/www/server/php/81/bin/php" ]; then
    PHP_BIN="/www/server/php/81/bin/php"
else
    PHP_BIN=$(which php 2>/dev/null || echo "/usr/bin/php")
fi

# ─── Parse argumen ────────────────────────────────────────────
for arg in "$@"; do
    case $arg in
        --method=*)   METHOD="${arg#*=}" ;;
        --app-dir=*)  APP_DIR="${arg#*=}" ;;
        --php=*)      PHP_BIN="${arg#*=}" ;;
        --interval=*) INTERVAL="${arg#*=}" ;;
        --user=*)     RUN_USER="${arg#*=}" ;;
    esac
done

# ─── Validasi ─────────────────────────────────────────────────
if [ ! -f "$APP_DIR/artisan" ]; then
    echo "ERROR: artisan tidak ditemukan di $APP_DIR"
    echo "Gunakan --app-dir=/path/ke/project"
    exit 1
fi

if [ ! -f "$PHP_BIN" ]; then
    echo "ERROR: PHP tidak ditemukan di $PHP_BIN"
    echo "Gunakan --php=/path/ke/php"
    exit 1
fi

echo "============================================================"
echo " ONU Sync Service Installer"
echo " Metode  : $METHOD"
echo " App Dir : $APP_DIR"
echo " PHP     : $PHP_BIN"
echo " Interval: ${INTERVAL}s"
echo " User    : $RUN_USER"
echo "============================================================"
echo ""

# Pastikan storage/logs writable
mkdir -p "$APP_DIR/storage/logs"
chown -R "$RUN_USER":"$RUN_USER" "$APP_DIR/storage" 2>/dev/null || true
chmod -R 775 "$APP_DIR/storage"

# ─── Method: Supervisor (AAPanel) ─────────────────────────────
if [ "$METHOD" = "supervisor" ]; then
    CONF_FILE="/etc/supervisor/conf.d/onu-sync.conf"

    if ! command -v supervisorctl &> /dev/null; then
        echo "Supervisor belum terinstall. Install dulu:"
        echo "  apt-get install -y supervisor"
        echo "Atau via AAPanel: Software Store → Supervisor"
        exit 1
    fi

    cat > "$CONF_FILE" << EOF
[program:onu-sync]
command=$PHP_BIN $APP_DIR/artisan onu:sync --loop --interval=$INTERVAL
directory=$APP_DIR
user=$RUN_USER
autostart=true
autorestart=true
startretries=5
startsecs=5
stopwaitsecs=30
stdout_logfile=$APP_DIR/storage/logs/onu-service.log
stdout_logfile_maxbytes=50MB
stdout_logfile_backups=7
stderr_logfile=$APP_DIR/storage/logs/onu-service-error.log
stderr_logfile_maxbytes=10MB
stderr_logfile_backups=3
EOF

    supervisorctl reread
    supervisorctl update
    supervisorctl start onu-sync

    echo ""
    echo "✓ Supervisor service 'onu-sync' berhasil diinstall dan dijalankan."
    echo ""
    echo "Perintah:"
    echo "  Status : supervisorctl status onu-sync"
    echo "  Stop   : supervisorctl stop onu-sync"
    echo "  Restart: supervisorctl restart onu-sync"
    echo "  Log    : tail -f $APP_DIR/storage/logs/onu-service.log"
fi

# ─── Method: systemd ──────────────────────────────────────────
if [ "$METHOD" = "systemd" ]; then
    SERVICE_FILE="/etc/systemd/system/onu-sync.service"

    cat > "$SERVICE_FILE" << EOF
[Unit]
Description=ONU Sync Service - Billing ISP
After=network.target mysql.service
Wants=mysql.service

[Service]
Type=simple
User=$RUN_USER
Group=$RUN_USER
WorkingDirectory=$APP_DIR
ExecStart=$PHP_BIN $APP_DIR/artisan onu:sync --loop --interval=$INTERVAL
Restart=always
RestartSec=10
StandardOutput=append:$APP_DIR/storage/logs/onu-service.log
StandardError=append:$APP_DIR/storage/logs/onu-service-error.log
LimitNOFILE=65536
TimeoutStopSec=30

[Install]
WantedBy=multi-user.target
EOF

    systemctl daemon-reload
    systemctl enable onu-sync
    systemctl start onu-sync

    echo ""
    echo "✓ systemd service 'onu-sync' berhasil diinstall dan dijalankan."
    echo ""
    echo "Perintah:"
    echo "  Status : systemctl status onu-sync"
    echo "  Stop   : systemctl stop onu-sync"
    echo "  Restart: systemctl restart onu-sync"
    echo "  Log    : journalctl -u onu-sync -f"
    echo "           tail -f $APP_DIR/storage/logs/onu-service.log"
fi

# ─── Method: cron ─────────────────────────────────────────────
if [ "$METHOD" = "cron" ]; then
    CRON_JOB="*/5 * * * * $RUN_USER $PHP_BIN $APP_DIR/artisan onu:sync >> $APP_DIR/storage/logs/onu-cron.log 2>&1"
    CRON_FILE="/etc/cron.d/onu-sync"

    echo "$CRON_JOB" > "$CRON_FILE"
    chmod 644 "$CRON_FILE"

    echo ""
    echo "✓ Cron job berhasil dibuat di $CRON_FILE"
    echo "  Sync berjalan setiap 5 menit."
    echo ""
    echo "  Log: tail -f $APP_DIR/storage/logs/onu-cron.log"
    echo ""
    echo "  Untuk hapus: rm $CRON_FILE"
fi

echo ""
echo "Selesai!"
