#!/usr/bin/env bash
set -Eeuo pipefail
IFS=$'\n\t'

PROJECT_ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd -P)"
PID_DIR="${PROJECT_ROOT}/private/storage/tmp"
LOG_DIR="${PROJECT_ROOT}/private/storage/logs"
PHP_PID_FILE="${PID_DIR}/php-dev.pid"
PHP_HOST="${DEV_PHP_HOST:-127.0.0.1}"
PHP_PORT="${DEV_PHP_PORT:-8080}"
DOC_ROOT="${PROJECT_ROOT}/public"

mkdir -p "$PID_DIR" "$LOG_DIR"

log_info() { printf '[INFO] %s\n' "$*"; }
log_ok()   { printf '[ OK ] %s\n' "$*"; }
log_warn() { printf '[WARN] %s\n' "$*"; }
log_err()  { printf '[ERR ] %s\n' "$*" >&2; }

usage() {
  cat <<'EOF'
Kullanim:
  ./scripts/services.sh <komut> [servis_adi]

Komutlar:
  start | up               Yerel PHP gelistirme sunucusunu baslatir
  stop | down              Yerel PHP gelistirme sunucusunu durdurur
  restart                  Yeniden baslatir
  status                   Calisma ortamini ve servis durumlarini listeler
  check                    Gerekli arac ve servis baglantilarini denetler
  service-start <ad>       Sistem/yerel servisini acar (mysql, redis, nginx, mariadb)
  service-stop <ad>        Sistem/yerel servisini kapatir (mysql, redis, nginx, mariadb)
EOF
}

is_running_pid() {
  local pid_file="$1"
  [[ -f "$pid_file" ]] || return 1
  local pid
  pid="$(cat "$pid_file")"
  [[ -n "$pid" ]] && kill -0 "$pid" 2>/dev/null
}

start_dev() {
  command -v php >/dev/null 2>&1 || { log_err "php bulunamadi."; exit 1; }
  if is_running_pid "$PHP_PID_FILE"; then
    log_warn "PHP sunucusu zaten calisiyor (PID: $(cat "$PHP_PID_FILE"))."
    return 0
  fi
  nohup php -S "${PHP_HOST}:${PHP_PORT}" -t "$DOC_ROOT" >"${LOG_DIR}/php-dev.log" 2>&1 &
  local pid="$!"
  printf '%s\n' "$pid" > "$PHP_PID_FILE"
  sleep 0.3
  if kill -0 "$pid" 2>/dev/null; then
    log_ok "PHP gelistirme sunucusu baslatildi: http://${PHP_HOST}:${PHP_PORT} (PID: ${pid})"
  else
    rm -f "$PHP_PID_FILE"
    log_err "PHP sunucusu baslatilamadi; ${LOG_DIR}/php-dev.log dosyasini kontrol edin."
    exit 1
  fi
}

stop_dev() {
  if is_running_pid "$PHP_PID_FILE"; then
    local pid
    pid="$(cat "$PHP_PID_FILE")"
    kill "$pid" 2>/dev/null || true
    rm -f "$PHP_PID_FILE"
    log_ok "PHP gelistirme sunucusu durduruldu (PID: ${pid})."
  else
    rm -f "$PHP_PID_FILE"
    log_info "Calisan yerel PHP sunucusu bulunamadi."
  fi
}

manage_system_service() {
  local action="$1"
  local svc="${2:-}"
  [[ -n "$svc" ]] || { log_err "Servis adi belirtmelisiniz (orn: mysql, redis, nginx)."; exit 2; }
  case "$svc" in
    mysql|mariadb|redis|nginx|php-fpm|postgresql) ;;
    *) log_err "Desteklenmeyen servis adi: '$svc'"; exit 2 ;;
  esac

  if command -v systemctl >/dev/null 2>&1; then
    sudo systemctl "$action" "$svc" && log_ok "Servis '${svc}' -> '${action}' tamamlandi."
  elif command -v service >/dev/null 2>&1; then
    sudo service "$svc" "$action" && log_ok "Servis '${svc}' -> '${action}' tamamlandi."
  elif command -v brew >/dev/null 2>&1; then
    if [[ "$action" == "start" ]]; then
      brew services start "$svc" && log_ok "Homebrew servis '${svc}' acildi."
    else
      brew services stop "$svc" && log_ok "Homebrew servis '${svc}' kapatildi."
    fi
  else
    log_err "Sistem servis yoneticisi (systemctl/service/brew) bulunamadi."
    exit 1
  fi
}

show_status() {
  if is_running_pid "$PHP_PID_FILE"; then
    printf '  php-dev (%s:%s) : CALISIYOR (PID %s)\n' "$PHP_HOST" "$PHP_PORT" "$(cat "$PHP_PID_FILE")"
  else
    printf '  php-dev (%s:%s) : DURDURULDU\n' "$PHP_HOST" "$PHP_PORT"
  fi
  for bin in php phpstan esbuild mysql git; do
    if command -v "$bin" >/dev/null 2>&1; then
      printf '  arac %-10s : MEVCUT (%s)\n' "$bin" "$(command -v "$bin")"
    elif [[ "$bin" == "esbuild" && -x "${PROJECT_ROOT}/bin/esbuild" ]]; then
      printf '  arac %-10s : MEVCUT (%s)\n' "$bin" "${PROJECT_ROOT}/bin/esbuild"
    else
      printf '  arac %-10s : EKSIK\n' "$bin"
    fi
  done
}

check_env() {
  local ok=1
  if command -v php >/dev/null 2>&1; then
    log_ok "PHP surumu: $(php -v | head -n 1)"
  else
    log_err "PHP kurulu degil."
    ok=0
  fi

  if [[ -x "${PROJECT_ROOT}/bin/esbuild" ]] || command -v esbuild >/dev/null 2>&1; then
    log_ok "esbuild binary erisilebilir."
  else
    log_warn "esbuild binary bulunamadi (bin/esbuild veya PATH icinde esbuild gerekir)."
  fi

  if [[ "$ok" -ne 1 ]]; then
    exit 1
  fi
}

cmd="${1:-status}"
case "$cmd" in
  start|up) start_dev ;;
  stop|down) stop_dev ;;
  restart) stop_dev; start_dev ;;
  status) show_status ;;
  check) check_env ;;
  service-start) manage_system_service "start" "${2:-}" ;;
  service-stop) manage_system_service "stop" "${2:-}" ;;
  -h|--help) usage ;;
  *) log_err "Bilinmeyen komut: '$cmd'"; usage; exit 2 ;;
esac
