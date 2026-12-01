#!/usr/bin/env bash
set -Eeuo pipefail
IFS=$'\n\t'

PROJECT_ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd -P)"
MODE="prod"
TARGET_PUBLIC_DIR="html_public"
CLEAN_ONLY=0

log_info() { printf '[INFO] %s\n' "$*"; }
log_ok()   { printf '[ OK ] %s\n' "$*"; }
log_err()  { printf '[ERR ] %s\n' "$*" >&2; }

trap 'log_err "Build sirasinda satir ${LINENO} civarinda hata olustu."; exit 1' ERR

while [[ $# -gt 0 ]]; do
  case "$1" in
    --dev) MODE="dev"; shift ;;
    --prod) MODE="prod"; shift ;;
    --public-dir)
      case "${2:-}" in
        html_public|public_html) TARGET_PUBLIC_DIR="$2"; shift 2 ;;
        *) log_err "Gecersiz --public-dir: '${2:-}'"; exit 2 ;;
      esac
      ;;
    --clean) CLEAN_ONLY=1; shift ;;
    -h|--help)
      echo "Kullanim: ./scripts/build.sh [--dev|--prod] [--public-dir html_public|public_html] [--clean]"
      exit 0
      ;;
    *) log_err "Bilinmeyen secenek: '$1'"; exit 2 ;;
  esac
done

RELEASE_ROOT="${PROJECT_ROOT}/release"
REL_PUBLIC="${RELEASE_ROOT}/${TARGET_PUBLIC_DIR}"
REL_PRIVATE="${RELEASE_ROOT}/private"

if [[ "$CLEAN_ONLY" -eq 1 ]]; then
  rm -rf "$REL_PUBLIC" "$REL_PRIVATE"
  rm -f "${PROJECT_ROOT}/public/assets/js/"*.bundle.js "${PROJECT_ROOT}/public/assets/js/"*.bundle.js.map \
        "${PROJECT_ROOT}/public/assets/css/"*.bundle.css "${PROJECT_ROOT}/public/assets/css/"*.bundle.css.map
  log_ok "Derleme ciktilari temizlendi."
  exit 0
fi

for required_path in "public" "private" "database/migrations" "database/seeds"; do
  if [[ ! -d "${PROJECT_ROOT}/${required_path}" ]]; then
    log_err "Build icin gerekli kaynak dizin eksik: ${required_path}"
    exit 1
  fi
done

for required_file in "database/seeds/core_seed.php" "database/seeds/demo_seed.php"; do
  if [[ ! -f "${PROJECT_ROOT}/${required_file}" ]]; then
    log_err "Build icin gerekli kaynak dosya eksik: ${required_file}"
    exit 1
  fi
done

ESBUILD_BIN=""
if [[ -x "${PROJECT_ROOT}/bin/esbuild" ]]; then
  ESBUILD_BIN="${PROJECT_ROOT}/bin/esbuild"
elif command -v esbuild >/dev/null 2>&1; then
  ESBUILD_BIN="$(command -v esbuild)"
else
  log_err "esbuild binary bulunamadi. bin/esbuild yerlestirin veya PATH'e ekleyin."
  exit 1
fi

JS_ENTRY="${PROJECT_ROOT}/public/assets/js/app.js"
CSS_ENTRY="${PROJECT_ROOT}/public/assets/css/app.css"
JS_OUT="${PROJECT_ROOT}/public/assets/js/app.bundle.js"
CSS_OUT="${PROJECT_ROOT}/public/assets/css/app.bundle.css"

ESBUILD_COMMON=(--bundle --target=es2026)
if [[ "$MODE" == "prod" ]]; then
  ESBUILD_COMMON+=(--minify)
else
  ESBUILD_COMMON+=(--sourcemap)
fi

[[ -f "$JS_ENTRY" ]] && "$ESBUILD_BIN" "$JS_ENTRY" "${ESBUILD_COMMON[@]}" --outfile="$JS_OUT"
[[ -f "$CSS_ENTRY" ]] && "$ESBUILD_BIN" "$CSS_ENTRY" "${ESBUILD_COMMON[@]}" --outfile="$CSS_OUT"

rm -rf "$REL_PUBLIC" "$REL_PRIVATE"
mkdir -p "$REL_PUBLIC" "$REL_PRIVATE"

cp -a "${PROJECT_ROOT}/public/." "$REL_PUBLIC/"
cp -a "${PROJECT_ROOT}/private/." "$REL_PRIVATE/"
mkdir -p "${REL_PRIVATE}/database" "${REL_PRIVATE}/config"
cp -a "${PROJECT_ROOT}/database/." "${REL_PRIVATE}/database/"
if [[ -d "${PROJECT_ROOT}/config" ]]; then
  cp -a "${PROJECT_ROOT}/config/." "${REL_PRIVATE}/config/"
fi

if [[ ! -f "${REL_PRIVATE}/database/seeds/core_seed.php" || ! -f "${REL_PRIVATE}/database/seeds/demo_seed.php" ]]; then
  log_err "Release paketinde core/demo seed dosyalari eksik."
  exit 1
fi

if find "$REL_PUBLIC" -type f \( -name ".env" -o -name ".env.local" -o -name "*.key" -o -name "*.pem" -o -name "*.sql" \) -print -quit | grep -q .; then
  log_err "Public release paketinde gizli dosya veya veritabani kaynagi bulundu."
  exit 1
fi

if find "$REL_PRIVATE" -type f \( -name ".env" -o -name ".env.local" -o -name "*.key" -o -name "*.pem" \) -print -quit | grep -q .; then
  log_err "Private release paketinde paketlenmemesi gereken gizli dosya bulundu."
  exit 1
fi

rm -rf "${REL_PRIVATE}/storage/logs/"* "${REL_PRIVATE}/storage/cache/"* "${REL_PRIVATE}/storage/tmp/"* "${REL_PRIVATE}/storage/sessions/"* 2>/dev/null || true
find "$RELEASE_ROOT" -name ".DS_Store" -delete 2>/dev/null || true

log_ok "Build tamamlandi (mod: ${MODE}) -> release/${TARGET_PUBLIC_DIR} ve release/private hazir."
