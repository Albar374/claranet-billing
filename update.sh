#!/usr/bin/env bash
# =============================================================================
# skynet-billing — UPDATER DI HOST (Billing + MyAsistant) dari GitHub.
#
# Container tidak bisa membangun ulang dirinya sendiri, jadi proses update
# (git pull + docker compose up -d --build) dijalankan di HOST oleh skrip ini.
# Tombol "Update" di aplikasi billing hanya menitipkan permintaan (file penanda
# di docker/update-signal/request.json); skrip ini yang mengeksekusi.
#
# Update diambil dari RILIS (tag) TERAKHIR di GitHub bila ada; kalau belum ada
# rilis, memakai commit terakhir di branch.
#
# TIDAK ADA update terjadwal otomatis — update hanya berjalan saat tombol
# "Update" di aplikasi diklik (atau saat Anda menjalankan `--now` manual).
#
# Mode:
#   ./update.sh --now            Update sekarang (git pull + rebuild semua).
#   ./update.sh --watch-once     Jalankan HANYA bila tombol UI menitipkan permintaan.
#   ./update.sh --enable-button  Pasang cron watcher (tiap menit) utk mengantar
#                                klik tombol ke host. Watcher TIDAK meng-update
#                                apa pun kecuali tombol ditekan.
#   ./update.sh --disable-button Hapus cron watcher.
#   ./update.sh --check          Tulis rilis (tag) terbaru ke update-signal/latest.json
#                                lewat git (dipakai UI bila repo privat tanpa token).
# =============================================================================
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
cd "$SCRIPT_DIR"

BRANCH="${BRANCH:-main}"
SIGNAL_DIR="$SCRIPT_DIR/docker/update-signal"
REQUEST_FILE="$SIGNAL_DIR/request.json"
PROGRESS_FILE="$SIGNAL_DIR/progress.json"
VERSION_FILE="$SIGNAL_DIR/current_version"   # dibaca container utk tampilkan versi terpasang
BUILD_FAILED_FILE="$SIGNAL_DIR/build_failed"  # berisi tag yang build-nya gagal → boleh dicoba ulang
LOG_FILE="$SIGNAL_DIR/update.log"
LATEST_FILE="$SIGNAL_DIR/latest.json"         # rilis terbaru menurut git host (repo privat)
CHECK_FILE="$SIGNAL_DIR/check.json"           # UI minta latest.json disegarkan
BACKUP_DIR="$SCRIPT_DIR/docker/backups"      # cadangan DB sebelum migrate (jaring pengaman)
KEEP_BACKUPS="${KEEP_BACKUPS:-10}"           # simpan N backup terbaru

mkdir -p "$SIGNAL_DIR" "$BACKUP_DIR"

log() { printf '%s %s\n' "$(date '+%F %T')" "$*" | tee -a "$LOG_FILE" >&2; }

# Escaper string JSON minimal (untuk pesan progress).
json_str() { local s=${1//\\/\\\\}; s=${s//\"/\\\"}; s=${s//$'\n'/ }; printf '"%s"' "$s"; }

# progress <percent> <message> [status]
progress() {
  printf '{"percent":%s,"message":%s,"status":"%s"}\n' \
    "$1" "$(json_str "$2")" "${3:-running}" > "$PROGRESS_FILE"
}

current_sha() { git rev-parse --short HEAD 2>/dev/null || echo "unknown"; }

# Tag rilis terbaru di remote (lewat kredensial git host, mis. deploy key SSH) →
# latest.json. Repo privat tanpa token GitHub tetap bisa dicek dari UI. Gagal = diam.
refresh_latest() {
  local tag
  tag="$(git ls-remote --tags --refs origin 'v*' 2>>"$LOG_FILE" | awk -F/ '{print $NF}' | sort -V | tail -1)" || tag=""
  [ -n "$tag" ] || return 0
  printf '{"tag":"%s","version":"%s","checked_at":"%s"}\n' "$tag" "${tag#v}" "$(date -Iseconds)" > "$LATEST_FILE"
}

# Versi kode yang sedang terpasang (billing/version.txt di working tree, mis. hasil deploy branch).
installed_ver() { tr -d ' \r\n' < "$SCRIPT_DIR/billing/version.txt" 2>/dev/null; }
# ver_gt A B → sukses bila versi A lebih baru dari B (urutan sort -V).
ver_gt() { [ "$1" != "$2" ] && [ "$(printf '%s\n%s\n' "$1" "$2" | sort -V | tail -1)" = "$1" ]; }

# Cadangkan SELURUH database MariaDB sebelum migrate. Dump dijalankan DI DALAM
# container db (password diambil dari env container, tidak muncul di host).
# Return 0 = sukses ATAU dilewati karena db belum jalan (fresh install);
# Return 1 = db jalan tapi dump gagal → pemanggil WAJIB batalkan update.
backup_db() {
  if [ -z "$(docker compose ps -q db 2>/dev/null)" ]; then
    log "backup DB dilewati: container db belum berjalan (kemungkinan instalasi baru)"
    return 0
  fi

  local out; out="$BACKUP_DIR/db-$(date '+%Y%m%d-%H%M%S').sql.gz"
  log "backup DB → $out"
  if docker compose exec -T db sh -c \
      'D=$(command -v mariadb-dump || command -v mysqldump); exec "$D" -uroot -p"$MARIADB_ROOT_PASSWORD" --all-databases --single-transaction --routines --triggers --events' \
      2>>"$LOG_FILE" | gzip > "$out" && [ -s "$out" ]; then
    log "backup DB OK ($(du -h "$out" | cut -f1))"
    # Rotasi: sisakan N terbaru.
    ls -1t "$BACKUP_DIR"/db-*.sql.gz 2>/dev/null | tail -n +"$((KEEP_BACKUPS + 1))" | xargs -r rm -f || true
    return 0
  fi

  rm -f "$out"
  log "backup DB GAGAL"
  return 1
}

# Jalankan migrate secara eksplisit setelah rebuild → menyesuaikan kolom DB
# dengan kode terbaru. Idempoten: bila sudah ter-migrate (oleh entrypoint),
# tidak ada yang berubah. Migrasi bersifat additif (tidak menghapus data).
run_migrate() {
  progress 75 "Menyesuaikan kolom database (migrate)..."
  # Tunggu container app siap (maks ~60 dtk) sebelum artisan.
  local i=0
  until docker compose exec -T app php -v >/dev/null 2>&1; do
    i=$((i + 1)); [ "$i" -ge 30 ] && { log "app belum siap untuk migrate, dilewati (entrypoint tetap migrate otomatis)"; return 0; }
    sleep 2
  done
  # Kunci yang sama dengan entrypoint & autoMigrate: tunggu migrate lain selesai dulu
  # (container app yang baru start juga menjalankan migrate) supaya tidak balapan.
  if docker compose exec -T app sh -c 'cd /var/www && L=storage/app/.migrate-running.lock; { mkdir -p storage/app && touch "$L" && chmod 666 "$L"; } 2>/dev/null; if command -v flock >/dev/null 2>&1; then exec flock -w 900 "$L" php artisan migrate --force; else exec php artisan migrate --force; fi' >>"$LOG_FILE" 2>&1; then
    log "migrate OK — kolom database disesuaikan"
  else
    log "PERINGATAN: migrate mengembalikan error (lihat update.log). Backup DB tersedia di docker/backups/."
  fi
}

# Siapkan .env untuk mesin CCTV (idempoten): CCTV_SSO_SECRET acak bila kosong
# & profile "cctv" di COMPOSE_PROFILES (kecuali CCTV_ENABLED=false).
# Tidak mengubah nilai lain di .env.
ensure_cctv_env() {
  [ -f "$SCRIPT_DIR/.env" ] || return 0
  local envf="$SCRIPT_DIR/.env" cur tmp secret
  cur="$({ grep -E '^CCTV_SSO_SECRET=' "$envf" || true; } | head -1 | cut -d= -f2-)"
  if [ -z "$cur" ]; then
    if command -v openssl >/dev/null 2>&1; then secret="$(openssl rand -hex 32)"
    else secret="$(head -c 32 /dev/urandom | od -An -tx1 | tr -d ' \n')"; fi
    tmp="$(mktemp)"
    if grep -qE '^CCTV_SSO_SECRET=' "$envf"; then
      awk -v v="$secret" 'BEGIN{FS=OFS="="} $1=="CCTV_SSO_SECRET"{print "CCTV_SSO_SECRET="v; next} {print}' "$envf" > "$tmp"
    else
      cat "$envf" > "$tmp"; printf 'CCTV_SSO_SECRET=%s\n' "$secret" >> "$tmp"
    fi
    cat "$tmp" > "$envf"; rm -f "$tmp"
    log "CCTV_SSO_SECRET dibuat (acak)"
  fi
  [ "$({ grep -E '^CCTV_ENABLED=' "$envf" || true; } | head -1 | cut -d= -f2-)" = "false" ] && return 0
  cur="$({ grep -E '^COMPOSE_PROFILES=' "$envf" || true; } | head -1 | cut -d= -f2-)"
  case ",${cur}," in *,cctv,*) return 0 ;; esac
  tmp="$(mktemp)"
  if grep -qE '^COMPOSE_PROFILES=' "$envf"; then
    awk -v v="${cur:+${cur},}cctv" 'BEGIN{FS=OFS="="} $1=="COMPOSE_PROFILES"{print "COMPOSE_PROFILES="v; next} {print}' "$envf" > "$tmp"
  else
    cat "$envf" > "$tmp"; printf 'COMPOSE_PROFILES=cctv\n' >> "$tmp"
  fi
  cat "$tmp" > "$envf"; rm -f "$tmp"
  log "profile cctv diaktifkan di COMPOSE_PROFILES"
}

do_update() {
  command -v git    >/dev/null 2>&1 || { progress 0 "git tidak terpasang di host." error; log "git hilang"; return 1; }
  docker compose version >/dev/null 2>&1 || { progress 0 "docker compose v2 tidak tersedia di host." error; log "compose hilang"; return 1; }

  progress 10 "Mengambil pembaruan dari GitHub..."
  log "git fetch (branch + tags)"
  git fetch --all --tags --prune >>"$LOG_FILE" 2>&1 || true

  # Sumber update = RILIS (tag) TERAKHIR bila ada; kalau belum ada tag, pakai
  # commit terakhir di branch. checkout -f memastikan working tree persis sama
  # dengan rilis (mengatasi "pull ditolak karena ada perubahan lokal"); .env &
  # file untracked (backup, data) tetap aman.
  local target UPDATE_VER=""
  target="$(git tag -l --sort=-v:refname | head -1)"
  if [ -n "$target" ]; then
    # Cegah DOWNGRADE: bila kode terpasang (mis. branch fitur) sudah lebih baru dari rilis
    # terakhir, jangan checkout rilis lama — itu akan menghapus fitur & API yang sedang dipakai.
    local inst; inst="$(installed_ver)"
    # Pengecualian: build rilis yang SAMA sebelumnya gagal (kode sudah ter-checkout, container masih
    # versi lama) → coba ulang, jangan dianggap sudah terpasang.
    local retry=""
    if [ -s "$BUILD_FAILED_FILE" ] && [ "$(tr -d ' \r\n' < "$BUILD_FAILED_FILE")" = "$target" ] && [ "${target#v}" = "${inst#v}" ]; then
      retry=1; log "build $target sebelumnya gagal — dicoba ulang"
    fi
    if [ -z "$retry" ] && [ -n "$inst" ] && ! ver_gt "${target#v}" "${inst#v}"; then
      log "rilis $target tidak lebih baru dari versi terpasang $inst — update dilewati (cegah downgrade)"
      printf '%s' "$inst" > "$VERSION_FILE"
      progress 100 "Sudah versi terbaru ($inst). Rilis GitHub $target tidak lebih baru, tidak ada yang diubah." done
      return 0
    fi
    log "update ke RILIS terakhir: $target"
    if ! git checkout -f "$target" >>"$LOG_FILE" 2>&1; then
      progress 0 "Gagal checkout rilis $target. Update dibatalkan." error
      log "checkout tag gagal"
      return 1
    fi
    UPDATE_VER="$target"
  else
    log "belum ada rilis/tag — update ke branch $BRANCH"
    if ! git checkout -f "$BRANCH" >>"$LOG_FILE" 2>&1 || ! git reset --hard "origin/$BRANCH" >>"$LOG_FILE" 2>&1; then
      progress 0 "git update gagal. Update dibatalkan." error
      log "checkout/reset branch gagal"
      return 1
    fi
    UPDATE_VER="dev-$(current_sha)"
  fi

  # Jaring pengaman: cadangkan DB SEBELUM migrate. Kalau backup gagal (padahal
  # db jalan), update DIBATALKAN demi keamanan data.
  progress 35 "Membuat cadangan database (jaring pengaman sebelum migrate)..."
  if ! backup_db; then
    progress 0 "Backup database gagal — update dibatalkan demi keamanan data. Cek docker/update-signal/update.log." error
    return 1
  fi

  ensure_cctv_env

  progress 45 "Membangun ulang aplikasi (billing + myasistant). Ini bisa beberapa menit..."
  log "docker compose up -d --build"
  if ! docker compose up -d --build >>"$LOG_FILE" 2>&1; then
    progress 0 "docker compose build gagal. Cek docker/update-signal/update.log di server." error
    log "compose build gagal"
    [ -n "$target" ] && printf '%s' "$target" > "$BUILD_FAILED_FILE"
    return 1
  fi

  # Sesuaikan kolom DB dengan kode terbaru (migrasi additif, tidak hapus data).
  run_migrate

  progress 90 "Membersihkan image lama..."
  docker image prune -f >>"$LOG_FILE" 2>&1 || true

  local ver; ver="${UPDATE_VER:-dev-$(current_sha)}"
  printf '%s' "$ver" > "$VERSION_FILE"
  rm -f "$BUILD_FAILED_FILE"
  progress 100 "Update selesai — versi $ver live (billing + myasistant). DB sudah dicadangkan & kolom disesuaikan; data tetap utuh." done
  log "update selesai: $ver"
}

case "${1:-}" in
  --now|--apply)
    do_update
    ;;
  --check)
    refresh_latest
    cat "$LATEST_FILE" 2>/dev/null || echo "Tag rilis tidak terbaca dari remote."
    ;;
  --watch-once)
    # Segarkan latest.json bila UI meminta (check.json) atau sudah > 30 menit.
    if [ -f "$CHECK_FILE" ] || [ ! -f "$LATEST_FILE" ] || [ -n "$(find "$LATEST_FILE" -mmin +30 2>/dev/null)" ]; then
      rm -f "$CHECK_FILE"
      refresh_latest || true
    fi
    if [ -f "$REQUEST_FILE" ]; then
      log "permintaan update dari UI terdeteksi"
      rm -f "$REQUEST_FILE"
      do_update
    fi
    ;;
  --enable-button|--install-cron)
    # Hanya watcher tombol (tiap menit). TIDAK ada jadwal update otomatis.
    # Baris lama `--auto` (bila pernah terpasang) ikut dibersihkan.
    SELF="$SCRIPT_DIR/update.sh"
    WATCH="* * * * * $SELF --watch-once >> $SIGNAL_DIR/cron.log 2>&1"
    ( crontab -l 2>/dev/null | grep -v 'update.sh --watch-once' | grep -v 'update.sh --auto' || true
      echo "$WATCH" ) | crontab -
    echo "Watcher tombol Update terpasang (cek permintaan tiap menit)."
    echo "Tidak ada update terjadwal — update hanya saat tombol diklik."
    ;;
  --disable-button|--uninstall-cron)
    ( crontab -l 2>/dev/null | grep -v 'update.sh --watch-once' | grep -v 'update.sh --auto' || true ) | crontab - || true
    echo "Watcher tombol Update dihapus."
    ;;
  *)
    echo "Pemakaian: $0 [--now|--watch-once|--check|--enable-button|--disable-button]"
    exit 1
    ;;
esac
