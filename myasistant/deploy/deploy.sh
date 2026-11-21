#!/usr/bin/env bash
#
# Deploy MyAsistant ke sebuah VPS Linux sebagai layanan systemd.
#
# Aplikasi ini satu binary statis dengan aset yang sudah ditanam di dalamnya,
# jadi tidak perlu Docker, Node, maupun runtime lain di server. Yang dikirim
# hanya satu berkas.
#
# Pakai:
#   SSHPASS='...' ./deploy/deploy.sh pandawa@10.1.200.16
#   ./deploy/deploy.sh pandawa@10.1.200.16            # pakai kunci SSH
#
# Variabel yang bisa diatur:
#   APP_PORT   port yang didengarkan, default 8080
#   REMOTE_DIR direktori tujuan, default /opt/myasistant
#   SUDO_PASS  kata sandi sudo, default sama dengan SSHPASS
#
set -euo pipefail

TARGET="${1:-}"
if [[ -z "$TARGET" ]]; then
  echo "pemakaian: $0 user@host" >&2
  exit 2
fi

APP_PORT="${APP_PORT:-8080}"
REMOTE_DIR="${REMOTE_DIR:-/opt/myasistant}"
SUDO_PASS="${SUDO_PASS:-${SSHPASS:-}}"
SERVICE=myasistant
REPO_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"

# sshpass hanya dipakai kalau SSHPASS diisi; kalau tidak, andalkan kunci SSH.
if [[ -n "${SSHPASS:-}" ]]; then
  command -v sshpass >/dev/null || { echo "sshpass tidak terpasang" >&2; exit 1; }
  SSH=(sshpass -e ssh -o StrictHostKeyChecking=accept-new)
  SCP=(sshpass -e scp -o StrictHostKeyChecking=accept-new)
else
  SSH=(ssh -o StrictHostKeyChecking=accept-new)
  SCP=(scp -o StrictHostKeyChecking=accept-new)
fi

# sshd di sebagian server menolak percobaan kata sandi yang pertama, jadi setiap
# panggilan dicoba beberapa kali sebelum menyerah. Tanpa ini deploy gagal secara
# acak di tengah jalan, yang jauh lebih membingungkan daripada gagal total.
ssh_tries() {
  local n=0
  until "$@"; do
    n=$((n + 1))
    if (( n >= 3 )); then return 1; fi
    sleep 2
  done
}

run_remote() { ssh_tries "${SSH[@]}" "$TARGET" "$@"; }

# run_remote_root menjalankan skrip dari stdin sebagai root.
#
# Jangan tergoda memakai `echo sandi | sudo -S bash -s`: pipa itu menjadi stdin
# milik bash, jadi skripnya tidak pernah terbaca dan perintahnya diam-diam tidak
# melakukan apa pun. Karena itu skrip dikirim sebagai berkas lebih dulu, baru
# dijalankan, sehingga stdin tetap bebas dipakai sudo untuk kata sandi.
run_remote_root() {
  local tmp
  tmp="$(mktemp)"
  cat > "$tmp"
  ssh_tries "${SCP[@]}" -q "$tmp" "$TARGET:/tmp/.myasistant-step.sh"
  rm -f "$tmp"
  if [[ -n "$SUDO_PASS" ]]; then
    ssh_tries "${SSH[@]}" "$TARGET" "echo '$SUDO_PASS' | sudo -S -p '' bash /tmp/.myasistant-step.sh; rc=\$?; rm -f /tmp/.myasistant-step.sh; exit \$rc"
  else
    ssh_tries "${SSH[@]}" "$TARGET" "sudo bash /tmp/.myasistant-step.sh; rc=\$?; rm -f /tmp/.myasistant-step.sh; exit \$rc"
  fi
}

echo "==> Memeriksa server"
ARCH="$(run_remote 'uname -m')"

# Port diambil dari .env yang sudah ada, supaya deploy ulang tidak memeriksa
# kesehatan di port yang salah setelah portnya diubah di server. Berkas .env
# hanya bisa dibaca root karena memuat kata sandi, jadi dibaca lewat sudo.
EXISTING_PORT="$(printf 'sed -n "s/^LISTEN_ADDR=.*:\\([0-9]\\{1,\\}\\)$/\\1/p" %s/.env 2>/dev/null | head -1\n' "$REMOTE_DIR" | run_remote_root 2>/dev/null | tr -dc '0-9')"
PORT_DARI_SERVER=0
if [[ -n "$EXISTING_PORT" && -z "${APP_PORT_OVERRIDE:-}" ]]; then
  APP_PORT="$EXISTING_PORT"
  PORT_DARI_SERVER=1
  echo "    memakai port yang sudah terpasang di server: $APP_PORT"
elif [[ -z "$EXISTING_PORT" ]]; then
  # Penting untuk diketahui, bukan disembunyikan: di server ini ada proxy yang
  # mendengarkan 8080, jadi pemeriksaan kesehatan di port dugaan bisa dijawab
  # oleh proxy dan deploy terlihat berhasil padahal layanannya mati.
  echo "    PERINGATAN: port tidak terbaca dari .env server, memakai dugaan $APP_PORT"
fi
case "$ARCH" in
  x86_64)  GOARCH=amd64 ;;
  aarch64) GOARCH=arm64 ;;
  *) echo "arsitektur $ARCH belum didukung skrip ini" >&2; exit 1 ;;
esac
echo "    $ARCH -> GOARCH=$GOARCH"

echo "==> Menguji dan membangun binary"
( cd "$REPO_DIR" && go test ./... >/dev/null )
VERSION="$(cd "$REPO_DIR" && git describe --tags --always 2>/dev/null || date +%Y%m%d-%H%M)"
( cd "$REPO_DIR" && CGO_ENABLED=0 GOOS=linux GOARCH="$GOARCH" \
    go build -trimpath -ldflags "-s -w -X github.com/ragil/myasistant.Version=$VERSION" \
    -o "bin/$SERVICE-linux-$GOARCH" ./cmd/myasistant )
echo "    versi $VERSION, $(du -h "$REPO_DIR/bin/$SERVICE-linux-$GOARCH" | cut -f1)"
# Sidik jari dipakai di akhir untuk membuktikan binary inilah yang terpasang,
# bukan binary lama yang kebetulan masih hidup.
SIDIK_LOKAL="$(shasum -a 256 "$REPO_DIR/bin/$SERVICE-linux-$GOARCH" 2>/dev/null || sha256sum "$REPO_DIR/bin/$SERVICE-linux-$GOARCH")"
SIDIK_LOKAL="${SIDIK_LOKAL%% *}"

echo "==> Mengunggah"
ssh_tries "${SCP[@]}" "$REPO_DIR/bin/$SERVICE-linux-$GOARCH" "$TARGET:/tmp/$SERVICE.new"

echo "==> Memasang"
if ! run_remote_root <<REMOTE
set -euo pipefail
id -u $SERVICE >/dev/null 2>&1 || useradd --system --home-dir $REMOTE_DIR --shell /usr/sbin/nologin $SERVICE
mkdir -p $REMOTE_DIR/data
install -o $SERVICE -g $SERVICE -m 0750 /tmp/$SERVICE.new $REMOTE_DIR/$SERVICE
rm -f /tmp/$SERVICE.new

# .env dibuat sekali saja, supaya deploy berikutnya tidak menimpa kata sandi
# dan pengaturan yang sudah dipakai.
if [[ ! -f $REMOTE_DIR/.env ]]; then
  ADMIN_PASS=\$(head -c 18 /dev/urandom | base64 | tr -d '/+=' | head -c 16)
  cat > $REMOTE_DIR/.env <<ENVFILE
APP_NAME=MyAsistant
APP_ENV=production
LISTEN_ADDR=0.0.0.0:$APP_PORT
BASE_URL=http://\$(hostname -I | awk '{print \$1}'):$APP_PORT
DATA_DIR=$REMOTE_DIR/data
TZ_NAME=Asia/Jakarta
LOG_LEVEL=INFO
ADMIN_USERNAME=admin
ADMIN_PASSWORD=\$ADMIN_PASS
AI_BASE_URL=https://api.9router.com/v1
AI_API_KEY=
AI_MODEL=openai/gpt-4o-mini
ENVFILE
  chown $SERVICE:$SERVICE $REMOTE_DIR/.env
  chmod 600 $REMOTE_DIR/.env
  echo "KREDENSIAL-AWAL admin \$ADMIN_PASS"
fi
chown -R $SERVICE:$SERVICE $REMOTE_DIR

cat > /etc/systemd/system/$SERVICE.service <<UNIT
[Unit]
Description=MyAsistant WhatsApp Gateway
Documentation=https://github.com/ragil/myasistant
After=network-online.target
Wants=network-online.target

[Service]
Type=simple
User=$SERVICE
Group=$SERVICE
WorkingDirectory=$REMOTE_DIR
EnvironmentFile=$REMOTE_DIR/.env
# Chrome (bot modem) needs a writable HOME; the data dir is the one path the
# service may write to under ProtectSystem=strict.
Environment=HOME=$REMOTE_DIR/data
ExecStart=$REMOTE_DIR/$SERVICE
Restart=always
RestartSec=5
# Pengetatan: layanan ini hanya perlu menulis ke direktori datanya sendiri.
NoNewPrivileges=true
PrivateTmp=true
ProtectSystem=strict
ProtectHome=true
ProtectKernelTunables=true
ProtectControlGroups=true
RestrictSUIDSGID=true
ReadWritePaths=$REMOTE_DIR/data
LimitNOFILE=65535

[Install]
WantedBy=multi-user.target
UNIT

systemctl daemon-reload
systemctl enable $SERVICE >/dev/null 2>&1 || true
systemctl restart $SERVICE
REMOTE
then
  # Tanpa ini kegagalan ssh di langkah pemasangan lolos begitu saja dan
  # pemeriksaan kesehatan di bawah "lulus" pada binary lama.
  echo "pemasangan gagal (ssh/sudo ditolak), binary baru TIDAK terpasang" >&2
  exit 1
fi

echo "==> Membuktikan binary baru yang terpasang"
# Dibaca sebagai root, bukan sebagai pengguna SSH. Binary terpasang dengan mode
# 0750 milik pengguna layanan, jadi pengguna biasa tidak bisa membacanya dan
# sha256sum keluar kosong. Percobaan pertama memakai run_remote biasa, dan
# akibatnya deploy yang sebenarnya berhasil dilaporkan gagal.
SIDIK_SERVER="$(printf 'sha256sum %s/%s 2>/dev/null | cut -d" " -f1\n' "$REMOTE_DIR" "$SERVICE" | run_remote_root 2>/dev/null | tr -dc 'a-f0-9')"
if [[ -z "$SIDIK_SERVER" ]]; then
  # Tidak terbaca bukan bukti gagal: langkah pemasangan di atas sudah
  # memeriksa status keluarannya sendiri. Jadi ini peringatan, lalu
  # pemeriksaan kesehatan di bawah yang menentukan.
  echo "    PERINGATAN: sidik jari di server tidak terbaca, verifikasi dilewati"
elif [[ "$SIDIK_SERVER" != "$SIDIK_LOKAL" ]]; then
  echo "binary di server BUKAN yang baru dibangun." >&2
  echo "  lokal : $SIDIK_LOKAL" >&2
  echo "  server: $SIDIK_SERVER" >&2
  exit 1
else
  echo "    sidik jari cocok, binary baru terpasang"
fi

echo "==> Menunggu layanan siap"
for i in $(seq 1 30); do
  # Dua syarat, bukan satu. Halaman login yang menjawab belum membuktikan
  # apa pun kalau yang menjawab adalah proxy di port dugaan; status systemd
  # yang membuktikan proses inilah yang hidup.
  if run_remote "systemctl is-active --quiet $SERVICE" 2>/dev/null &&
     run_remote "curl -fsS -o /dev/null -m 2 http://127.0.0.1:$APP_PORT/login" 2>/dev/null; then
    echo "    layanan hidup dan menjawab pada percobaan ke-$i"
    if [[ "$PORT_DARI_SERVER" != 1 ]]; then
      echo "    catatan: port $APP_PORT adalah dugaan, pastikan ini memang port MyAsistant"
    fi
    run_remote "echo 'alamat: http://'\$(hostname -I | awk '{print \$1}')':$APP_PORT'"
    exit 0
  fi
done

echo "layanan tidak menjawab, 30 baris log terakhir:" >&2
printf 'journalctl -u %s -n 40 --no-pager\n' "$SERVICE" | run_remote_root >&2
exit 1
