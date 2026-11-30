#!/usr/bin/env bash
set -Eeuo pipefail
IFS=$'\n\t'

PROJECT_ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd -P)"
FAILURES=0

log_ok()  { printf '[ OK ] %s\n' "$*"; }
log_warn(){ printf '[WARN] %s\n' "$*"; }
log_err() { printf '[ERR ] %s\n' "$*" >&2; FAILURES=$((FAILURES + 1)); }

for sh_file in "${PROJECT_ROOT}/scripts/"*.sh; do
  [[ -f "$sh_file" ]] || continue
  if bash -n "$sh_file"; then
    log_ok "Shell syntax gecerli: $(basename "$sh_file")"
  else
    log_err "Shell syntax hatasi: $(basename "$sh_file")"
  fi
done

if command -v php >/dev/null 2>&1; then
  while IFS= read -r -d '' php_file; do
    php -l "$php_file" >/dev/null || log_err "PHP lint hatasi: $php_file"
    if ! grep -q "declare(strict_types=1);" "$php_file"; then
      log_err "strict_types=1 eksik: $php_file"
    fi
  done < <(find "${PROJECT_ROOT}/public" "${PROJECT_ROOT}/private/src" -type f -name "*.php" -print0 2>/dev/null)
  log_ok "PHP lint ve strict_types kontrolu tamamlandi."
else
  log_warn "php komutu bulunamadi; PHP denetimleri atlandi."
fi

if command -v phpstan >/dev/null 2>&1; then
  if phpstan analyse --level=10 --no-progress; then
    log_ok "PHPStan Level 10 analizi basarili."
  else
    log_err "PHPStan Level 10 hatasi tespit edildi."
  fi
else
  log_warn "phpstan komutu bulunamadi; Level 10 analizi atlandi."
fi

if grep -rnE "private/storage|\.env\.local" "${PROJECT_ROOT}/public" 2>/dev/null; then
  log_err "public/ dizini icinde yasakli referans bulundu."
else
  log_ok "public/ ve private/ sinir kontrolu gecerli."
fi

if command -v git >/dev/null 2>&1 && git -C "$PROJECT_ROOT" rev-parse --is-inside-work-tree >/dev/null 2>&1; then
  origin_url="$(git -C "$PROJECT_ROOT" remote get-url origin 2>/dev/null || true)"
  if [[ "$origin_url" == "https://github.com/mehmetekinci21/shared-web-template.git" ]]; then
    log_ok "Git origin hedef repoya dogru bagli: $origin_url"
  else
    log_warn "Git origin farkli veya tanimsiz: '${origin_url}'"
  fi
fi

if [[ "$FAILURES" -gt 0 ]]; then
  log_err "Denetim ${FAILURES} hata ile tamamlandi."
  exit 1
fi

log_ok "Tum denetim adimlari basariyla tamamlandi."
