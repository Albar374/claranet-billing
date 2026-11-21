#!/usr/bin/env bash
# =============================================================================
# skynet-billing — installer SATU PERINTAH (Billing + MyAsistant dalam 1 VPS)
#
# Jalankan langsung dari GitHub:
#
#   curl -fsSL https://raw.githubusercontent.com/rglprnm/skynet-billing/main/install.sh | bash
#
# Atau dari dalam repo yang sudah di-clone:
#
#   ./install.sh
#
# Script ini: cek Docker → clone repo (bila perlu) → siapkan .env + generate
# semua secret acak → build & up semua service. Idempoten: aman dijalankan ulang
# (secret yang sudah diisi tidak ditimpa).
# =============================================================================
set -euo pipefail

REPO_URL="${REPO_URL:-https://github.com/rglprnm/skynet-billing.git}"
BRANCH="${BRANCH:-main}"
TARGET_DIR="${TARGET_DIR:-skynet-billing}"

c_green()  { printf '\033[0;32m%s\033[0m\n' "$*"; }
c_blue()   { printf '\033[0;34m%s\033[0m\n' "$*"; }
c_yellow() { printf '\033[0;33m%s\033[0m\n' "$*"; }
c_red()    { printf '\033[0;31m%s\033[0m\n' "$*" >&2; }
die()      { c_red "ERROR: $*"; exit 1; }

# --- 1. Preflight --------------------------------------------------------------
c_blue "==> Memeriksa kebutuhan (git, docker, docker compose)..."
command -v docker >/dev/null 2>&1 || die "Docker belum terpasang. Lihat https://docs.docker.com/engine/install/"
docker compose version >/dev/null 2>&1 || die "Docker Compose v2 belum tersedia (butuh 'docker compose')."
docker info >/dev/null 2>&1 || die "Docker daemon tidak berjalan atau user tanpa akses. Jalankan dengan sudo atau tambahkan user ke grup 'docker'."

# Generator secret: pakai openssl bila ada, fallback ke /dev/urandom.
gen_secret() {
  if command -v openssl >/dev/null 2>&1; then openssl rand -hex "${1:-16}"
  else head -c "$((${1:-16}*2))" /dev/urandom | od -An -tx1 | tr -d ' \n' | cut -c "1-$(( ${1:-16}*2 ))"; fi
}
gen_appkey() {
  if command -v openssl >/dev/null 2>&1; then printf 'base64:%s' "$(openssl rand -base64 32)"
  else printf 'base64:%s' "$(head -c 32 /dev/urandom | base64 | tr -d '\n')"; fi
}

# --- 2. Clone bila belum di dalam repo ----------------------------------------
if [ ! -f "docker-compose.yml" ] || [ ! -f ".env.example" ]; then
  command -v git >/dev/null 2>&1 || die "git belum terpasang (dibutuhkan untuk clone)."
  if [ -d "$TARGET_DIR/.git" ]; then
    c_blue "==> Repo sudah ada di ./$TARGET_DIR — menarik update..."
    git -C "$TARGET_DIR" pull --ff-only || c_yellow "   (git pull dilewati)"
  else
    c_blue "==> Meng-clone $REPO_URL (branch $BRANCH) → ./$TARGET_DIR ..."
    git clone --depth 1 --branch "$BRANCH" "$REPO_URL" "$TARGET_DIR"
  fi
  cd "$TARGET_DIR"
fi

# --- 3. Siapkan .env -----------------------------------------------------------
if [ ! -f ".env" ]; then
  c_blue "==> Membuat .env dari .env.example ..."
  cp .env.example .env
else
  c_yellow "==> .env sudah ada — hanya mengisi secret yang masih kosong/default."
fi

# set_env KEY VALUE  → set/replace KEY=VALUE di .env (aman untuk karakter khusus).
set_env() {
  local key="$1" val="$2" tmp
  tmp="$(mktemp)"
  if grep -qE "^${key}=" .env; then
    # Ganti baris; pakai awk agar nilai (base64/hex) tidak diinterpretasi regex.
    awk -v k="$key" -v v="$val" 'BEGIN{FS=OFS="="} $1==k{print k"="v; next} {print}' .env > "$tmp"
  else
    cat .env > "$tmp"; printf '%s=%s\n' "$key" "$val" >> "$tmp"
  fi
  mv "$tmp" .env
}
get_env() { { grep -E "^$1=" .env || true; } | head -1 | cut -d= -f2-; }

# Isi hanya bila nilai saat ini kosong atau masih placeholder contoh.
fill_if_default() {
  local key="$1" newval="$2"; shift 2
  local cur; cur="$(get_env "$key")"
  for def in "" "$@"; do
    if [ "$cur" = "$def" ]; then set_env "$key" "$newval"; return; fi
  done
}

c_blue "==> Generate secret acak (yang masih default)..."
DB_PASS="$(gen_secret 16)"
fill_if_default APP_KEY             "$(gen_appkey)"
fill_if_default DB_PASSWORD         "$DB_PASS"           "skynetsecret"
fill_if_default DB_B_PASSWORD       "$(get_env DB_PASSWORD)" "skynetsecret"
fill_if_default DB_ROOT_PASSWORD    "$(gen_secret 16)"   "rootsecret"
fill_if_default RADIUS_DB_PASSWORD  "$(gen_secret 16)"
fill_if_default WA_GATEWAY_KEY      "$(gen_secret 24)"
fill_if_default MYASISTANT_ADMIN_PASSWORD "$(gen_secret 12)" "ganti-password-ini"
fill_if_default MYASISTANT_API_KEY  "$(gen_secret 24)"
fill_if_default CCTV_SSO_SECRET     "$(gen_secret 32)"

# Profile cctv (mesin CCTV): tambahkan ke COMPOSE_PROFILES bila belum ada,
# kecuali CCTV_ENABLED=false. Profile lain yang sudah ada tidak diubah.
ensure_cctv_profile() {
  [ "$(get_env CCTV_ENABLED)" = "false" ] && return 0
  local cur; cur="$(get_env COMPOSE_PROFILES)"
  case ",${cur}," in *,cctv,*) return 0 ;; esac
  if [ -z "$cur" ]; then set_env COMPOSE_PROFILES "cctv"; else set_env COMPOSE_PROFILES "${cur},cctv"; fi
  c_blue "==> Profile 'cctv' diaktifkan (COMPOSE_PROFILES=$(get_env COMPOSE_PROFILES))."
}
ensure_cctv_profile

# --- 4. Build & jalankan -------------------------------------------------------
c_blue "==> Build & menjalankan semua service (billing + myasistant + db + ...)."
c_yellow "    Build pertama kali bisa beberapa menit."
docker compose up -d --build

# --- 5. Info akses -------------------------------------------------------------
APP_PORT="$(get_env APP_PORT)";                 APP_PORT="${APP_PORT:-8090}"
MYA_PORT="$(get_env MYASISTANT_PORT)";          MYA_PORT="${MYA_PORT:-8091}"
MYA_USER="$(get_env MYASISTANT_ADMIN_USERNAME)"; MYA_USER="${MYA_USER:-admin}"
MYA_PASS="$(get_env MYASISTANT_ADMIN_PASSWORD)"

echo
c_green "============================================================"
c_green " SELESAI — kedua aplikasi berjalan di satu VPS ini."
c_green "============================================================"
echo "  Billing     : http://<IP-SERVER>:${APP_PORT}"
echo "  MyAsistant  : http://<IP-SERVER>:${MYA_PORT}"
echo "  CCTV        : menu CCTV di billing (mesin: docker compose logs -f cctv)"
echo "                login: ${MYA_USER} / ${MYA_PASS}"
echo
echo "  Status      : docker compose ps"
echo "  Log billing : docker compose logs -f app"
echo "  Log myasistant : docker compose logs -f myasistant"
echo
c_yellow "  Secret otomatis tersimpan di file .env (JANGAN commit / bagikan)."
c_yellow "  Isi MYASISTANT_AI_API_KEY di .env lalu 'docker compose up -d myasistant'"
c_yellow "  untuk mengaktifkan fitur AI."
