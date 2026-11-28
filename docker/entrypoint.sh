#!/bin/sh
# Entrypoint molbe-billing: siapkan app lalu jalankan perintah (php-fpm / worker / scheduler).
set -e
cd /var/www

ROLE="${CONTAINER_ROLE:-app}"

# Pastikan direktori runtime writable ada. Filesystem container ter-reset ke
# state image tiap `up`/recreate. (Kepemilikan di-fix di akhir, SETELAH artisan
# — lihat catatan di bawah.)
mkdir -p storage/framework/cache/data storage/framework/sessions \
         storage/framework/views storage/logs bootstrap/cache

# Bersihkan manifest cache stale (mis. laravel/pail dari env dev) agar artisan
# tidak gagal "Class ... not found" saat boot. Laravel regenerasi otomatis.
rm -f bootstrap/cache/packages.php bootstrap/cache/services.php 2>/dev/null || true

# Tunggu database siap — maks ~60 detik.
DB_WAIT_HOST="${DB_HOST:-db}"
DB_WAIT_PORT="${DB_PORT:-3306}"
i=0
until php -r "exit(@fsockopen('${DB_WAIT_HOST}', ${DB_WAIT_PORT}) ? 0 : 1);" 2>/dev/null; do
  i=$((i+1)); [ "$i" -ge 30 ] && echo "DB tak kunjung siap, lanjut saja..." && break
  echo "Menunggu database ${DB_WAIT_HOST}:${DB_WAIT_PORT} ..."; sleep 2
done

# Hanya container utama (app) yang migrasi & bangun cache (hindari balapan antar container).
if [ "$ROLE" = "app" ]; then
  if [ -z "${APP_KEY:-}" ]; then
    echo "!! APP_KEY kosong. Set di .env (lihat: make key). Melanjutkan tanpa cache config."
  fi
  php artisan storage:link 2>/dev/null || true
  # Migrasi otomatis (AppServiceProvider::autoMigrate juga aktif).
  # Satu kunci bersama (storage/app/.migrate-running.lock) dipakai entrypoint, update.sh
  # dan autoMigrate supaya migrate tidak pernah berjalan dua kali bersamaan.
  MIGRATE_LOCK=storage/app/.migrate-running.lock
  { mkdir -p storage/app && touch "$MIGRATE_LOCK" && chmod 666 "$MIGRATE_LOCK"; } 2>/dev/null || true
  if command -v flock >/dev/null 2>&1; then
    flock -w 900 "$MIGRATE_LOCK" php artisan migrate --force || echo "migrate gagal/di-skip."
  else
    php artisan migrate --force || echo "migrate gagal/di-skip."
  fi
  # Cache hanya bila APP_KEY ada (config:cache butuh env lengkap).
  # Di-guard `|| true`: kegagalan cache TIDAK boleh membuat entrypoint keluar
  # (set -e) dan menggagalkan start container app — itu membuat seluruh billing
  # 500/502. Bila cache gagal, app tetap jalan tanpa cache.
  if [ -n "${APP_KEY:-}" ]; then
    php artisan config:cache || { echo "config:cache gagal — lanjut tanpa cache"; php artisan config:clear || true; }
    php artisan route:cache  || { echo "route:cache gagal — lanjut tanpa cache";  php artisan route:clear  || true; }
    php artisan view:cache   || { echo "view:cache gagal — lanjut tanpa cache";   php artisan view:clear   || true; }
  fi
fi

# PENTING: perintah artisan di atas berjalan sebagai root dan menulis cache file
# (mis. storage/framework/cache/data/<xx>/<yy>/...) sehingga subdir jadi milik
# root:root 755. php-fpm berjalan sebagai www-data dan tak bisa menulis ke dalam
# subdir milik root → error "failed to open stream: No such file or directory"
# (HTTP 500 di halaman yang menulis cache, mis. /login). Maka fix kepemilikan
# HARUS di sini, SETELAH artisan, sebelum fpm start.
chown -R www-data:www-data storage/framework storage/logs bootstrap/cache 2>/dev/null || true
chmod -R ug+rwX storage/framework storage/logs bootstrap/cache 2>/dev/null || true

# Disk upload Laravel ('public' & 'private' = storage/app/*). Named volume yang
# baru (mis. storage_private) dibuat milik root → www-data gagal tulis = HTTP 500.
# chown di sini otomatis memperbaiki kepemilikan volume saat container start.
# Hanya container 'app' yang melakukannya (hindari balapan antar container).
if [ "$ROLE" = "app" ]; then
  for d in storage/app storage/app/public storage/app/private storage/app/update-signal; do
    [ -d "$d" ] && chown www-data:www-data "$d" 2>/dev/null || true
  done
  [ -d storage/app/private ] && chown -R www-data:www-data storage/app/private 2>/dev/null || true
  # Folder penghubung tombol Update (bind mount, sering milik root di host).
  # www-data harus bisa menulis request.json/progress.json ke sini, kalau tidak
  # klik tombol Update → gagal tulis → HTTP 500.
  [ -d storage/app/update-signal ] && chmod 0777 storage/app/update-signal 2>/dev/null || true
fi

exec "$@"
